<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Basit dosya günlüğü (NFR-10, NFR-18). Parola, kart verisi veya jeton
 * gibi hassas veriler günlüğe yazılmaz; yalnızca olay ve kimlikler yazılır.
 */
final class Logger
{
    /** @param int $maxBytes 0 = döndürme yok; aşılırsa app.log → app.log.1 … $maxFiles (en eskisi silinir) */
    public function __construct(
        private readonly string $file,
        private readonly ?ClockInterface $clock = null,
        private readonly int $maxBytes = 0,
        private readonly int $maxFiles = 5,
    ) {
    }

    /** @param array<string, scalar|null> $context */
    public function info(string $event, array $context = []): void
    {
        $this->write('INFO', $event, $context);
    }

    /** @param array<string, scalar|null> $context */
    public function warning(string $event, array $context = []): void
    {
        $this->write('UYARI', $event, $context);
    }

    /** @param array<string, scalar|null> $context */
    public function error(string $event, array $context = []): void
    {
        $this->write('HATA', $event, $context);
    }

    /** @param array<string, scalar|null> $context */
    private function write(string $level, string $event, array $context): void
    {
        if ($this->file === '') {
            return;
        }
        $time = $this->clock?->now() ?? new \DateTimeImmutable();
        $line = sprintf(
            "[%s] %s %s %s\n",
            $time->format('Y-m-d H:i:s'),
            $level,
            $event,
            $context === [] ? '' : json_encode($context, JSON_UNESCAPED_UNICODE)
        );
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if ($this->maxBytes <= 0) {
            @file_put_contents($this->file, $line, FILE_APPEND | LOCK_EX);

            return;
        }
        // Döndürme ve yazma tek kilit altında yapılır; eşzamanlı yazımda satır kaybolmaz veya bozulmaz.
        $lock = @fopen($this->file . '.lock', 'c');
        if ($lock === false) {
            @file_put_contents($this->file, $line, FILE_APPEND | LOCK_EX);

            return;
        }
        try {
            if (flock($lock, LOCK_EX)) {
                clearstatcache(true, $this->file);
                if (is_file($this->file) && (int) filesize($this->file) >= $this->maxBytes) {
                    $this->rotate();
                }
                @file_put_contents($this->file, $line, FILE_APPEND);
                flock($lock, LOCK_UN);
            } else {
                @file_put_contents($this->file, $line, FILE_APPEND | LOCK_EX);
            }
        } finally {
            fclose($lock);
        }
    }

    /** app.log → app.log.1 → … → app.log.N; en eski dosya silinir. */
    private function rotate(): void
    {
        // Önce güncel dosya kenara alınır: Windows'ta başka süreç dosyayı açık tutuyorsa rename başarısız olur ve
        // zincir kaydırılmaz (aksi halde her yazımda eski dosyalar silinip tarihçe kaybolurdu).
        $moving = $this->file . '.donuyor';
        if (!@rename($this->file, $moving)) {
            return;
        }
        $keep = max(1, $this->maxFiles);
        @unlink($this->file . '.' . $keep);
        for ($i = $keep - 1; $i >= 1; $i--) {
            if (is_file($this->file . '.' . $i)) {
                @rename($this->file . '.' . $i, $this->file . '.' . ($i + 1));
            }
        }
        @rename($moving, $this->file . '.1');
    }

    /**
     * Verilen andan (dahil) bu yana yazılmış HATA kayıtlarının sayısı (olay uyarısı için).
     * Zaman damgaları günlüğü yazan saatle aynı biçimde karşılaştırılır.
     */
    public function countErrorsSince(\DateTimeImmutable $since): int
    {
        if ($this->file === '') {
            return 0;
        }
        $from = $since->format('Y-m-d H:i:s');
        $count = 0;
        // En yeni dosyadan geriye; pencere döndürülmüş dosyaya taşmış olabilir.
        foreach ([$this->file, $this->file . '.1'] as $path) {
            $handle = is_file($path) ? @fopen($path, 'rb') : false;
            if ($handle === false) {
                continue;
            }
            while (($line = fgets($handle)) !== false) {
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] HATA /', $line, $m) === 1 && $m[1] >= $from) {
                    $count++;
                }
            }
            fclose($handle);
        }

        return $count;
    }
}
