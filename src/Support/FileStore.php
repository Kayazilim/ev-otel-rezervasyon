<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Servis katmanı dosya G/Ç yapmaz (CLAUDE.md 4, ArchitectureTest); yedek ve simüle posta kutusu
 * dosya işlerini bu küçük sınıf üzerinden yapar. İş kuralı içermez, yalnızca dosya sistemi çağrılarını sarar.
 */
final class FileStore
{
    public function isFile(string $path): bool
    {
        return is_file($path);
    }

    public function isDir(string $path): bool
    {
        return is_dir($path);
    }

    /** Klasör yoksa oluşturur; var olması veya oluşturulması durumunda true. */
    public function ensureDir(string $path): bool
    {
        return is_dir($path) || @mkdir($path, 0775, true) || is_dir($path);
    }

    /** Dosya yoksa veya okunamazsa null. */
    public function read(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $content = file_get_contents($path);

        return $content === false ? null : $content;
    }

    public function write(string $path, string $content, bool $lock = false): bool
    {
        return @file_put_contents($path, $content, $lock ? LOCK_EX : 0) !== false;
    }

    public function rename(string $from, string $to): bool
    {
        return rename($from, $to);
    }

    public function delete(string $path): bool
    {
        return @unlink($path);
    }

    public function size(string $path): int
    {
        return (int) filesize($path);
    }

    /** @return list<string> glob eşleşen yollar */
    public function glob(string $pattern): array
    {
        return glob($pattern) ?: [];
    }

    /** @return list<string> klasördeki dosya/klasör adları (klasör yoksa boş) */
    public function names(string $dir): array
    {
        return is_dir($dir) ? (scandir($dir) ?: []) : [];
    }
}
