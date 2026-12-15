<?php

declare(strict_types=1);

namespace App\Support;

use App\Exception\StorageUnavailableException;
use InvalidArgumentException;

/**
 * Hız sınırı sayaçları: kova başına tek JSON dosyası (storage/ratelimit/<kova>.json), erişim <kova>.lock üzerinde
 * flock(LOCK_EX) altında; yazma .tmp + atomik rename() ile (yarım yazım sayaçları sıfırlamaz).
 * Dosyada yalnızca IP'nin HMAC özeti, sayaç ve pencere bitişi vardır; süresi dolan kayıtlar her yazmada ve
 * purge() ile (bin/gorev.php) temizlenir. Kova başına kayıt sayısı $maxEntries ile sınırlıdır.
 */
final class FileRateLimitStore implements RateLimitStoreInterface
{
    public function __construct(private readonly string $dir, private readonly int $maxEntries = 10000)
    {
    }

    /** IP özetlerinin HMAC tuzu: ilk kullanımda rastgele üretilir, dizinde tuz.key olarak kalır (git'e girmez). */
    public function secret(): string
    {
        $this->ensureDir();
        $path = $this->dir . '/tuz.key';
        $existing = is_file($path) ? trim((string) @file_get_contents($path)) : '';
        if ($existing !== '') {
            return $existing;
        }
        $new = bin2hex(random_bytes(32));
        // 'x': başka süreç aynı anda ürettiyse onun değerini kullan.
        $handle = @fopen($path, 'x');
        if ($handle === false) {
            $other = trim((string) @file_get_contents($path));

            return $other !== '' ? $other : $new;
        }
        fwrite($handle, $new);
        fclose($handle);

        return $new;
    }

    public function hit(string $bucket, string $keyHash, int $windowSeconds, int $now): array
    {
        $this->assertBucket($bucket);

        return $this->locked($bucket, function (string $file) use ($keyHash, $windowSeconds, $now): array {
            $entries = $this->load($file, $now);
            $entry = $entries[$keyHash] ?? ['count' => 0, 'resetAt' => $now + $windowSeconds];
            $entry['count']++;
            $entries[$keyHash] = $entry;
            if (count($entries) > $this->maxEntries) {
                // Yük artırma savunması: en erken bitecek kayıtlar atılır (geçerli kayıt korunur).
                $others = $entries;
                unset($others[$keyHash]);
                uasort($others, static fn (array $a, array $b): int => $a['resetAt'] <=> $b['resetAt']);
                $entries = array_slice($others, count($entries) - $this->maxEntries, null, true) + [$keyHash => $entry];
            }
            $this->save($file, $entries);

            return $entry;
        });
    }

    public function purge(int $now): int
    {
        if (!is_dir($this->dir)) {
            return 0;
        }
        $removed = 0;
        foreach (glob($this->dir . '/*.json') ?: [] as $path) {
            $bucket = basename($path, '.json');
            if (preg_match('/^[a-z_]{1,40}$/', $bucket) !== 1) {
                continue;
            }
            $removed += $this->locked($bucket, function (string $file) use ($now): int {
                $raw = $this->load($file, 0);
                $kept = $this->load($file, $now);
                if (count($kept) !== count($raw)) {
                    $this->save($file, $kept);
                }

                return count($raw) - count($kept);
            });
        }

        return $removed;
    }

    private function assertBucket(string $bucket): void
    {
        if (preg_match('/^[a-z_]{1,40}$/', $bucket) !== 1) {
            throw new InvalidArgumentException('Geçersiz hız sınırı kovası.');
        }
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new StorageUnavailableException('Hız sınırı deposuna yazılamıyor.');
        }
    }

    /**
     * @template T
     * @param callable(string): T $work argüman: kova veri dosyasının yolu
     * @return T
     */
    private function locked(string $bucket, callable $work): mixed
    {
        $this->ensureDir();
        $lock = @fopen($this->dir . '/' . $bucket . '.lock', 'c');
        if ($lock === false) {
            throw new StorageUnavailableException('Hız sınırı deposuna yazılamıyor.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new StorageUnavailableException('Hız sınırı deposuna yazılamıyor.');
            }

            return $work($this->dir . '/' . $bucket . '.json');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<string, array{count: int, resetAt: int}> bozuk kayıtlar ve süresi dolanlar ($now'dan küçük/eşit) atılır */
    private function load(string $file, int $now): array
    {
        $decoded = is_file($file) ? json_decode((string) @file_get_contents($file), true) : [];
        $entries = [];
        foreach (is_array($decoded) ? $decoded : [] as $hash => $stored) {
            if (is_string($hash) && is_array($stored) && is_int($stored['count'] ?? null) && is_int($stored['resetAt'] ?? null) && $stored['resetAt'] > $now) {
                $entries[$hash] = ['count' => $stored['count'], 'resetAt' => $stored['resetAt']];
            }
        }

        return $entries;
    }

    /** @param array<string, array{count: int, resetAt: int}> $entries */
    private function save(string $file, array $entries): void
    {
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, json_encode($entries, JSON_THROW_ON_ERROR)) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new StorageUnavailableException('Hız sınırı deposuna yazılamıyor.');
        }
    }
}
