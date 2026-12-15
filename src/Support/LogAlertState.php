<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Günlük olay uyarısının son gönderim zamanı (NFR-10, OWASP A09). ER'ye tablo eklenmez; küçük bir durum dosyasıdır.
 * Aynı pencere için ikinci bildirimi önlemek içindir; içinde yalnızca bir zaman damgası bulunur.
 */
final class LogAlertState
{
    public function __construct(private readonly string $file)
    {
    }

    public function lastAlertAt(): ?\DateTimeImmutable
    {
        if (!is_file($this->file)) {
            return null;
        }
        $raw = trim((string) @file_get_contents($this->file));
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw);

        return $time === false ? null : $time;
    }

    /**
     * Oku-karar ver-yaz akışını çakışan çalıştırmalara karşı tek kilit altında yürütür (aynı olay için çift bildirim olmaz).
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function exclusive(callable $work): mixed
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $lock = @fopen($this->file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            if ($lock !== false) {
                fclose($lock);
            }

            return $work(); // kilit alınamazsa uyarı kaçırılmasın
        }
        try {
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function markAlert(\DateTimeImmutable $at): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->file, $at->format('Y-m-d H:i:s'), LOCK_EX);
    }
}
