<?php

declare(strict_types=1);

namespace App\Support;

/**
 * config/app.php değerlerinin tip güvenli hâli. Servisler bu nesneyi alır.
 */
final class Settings
{
    /** NFR-15 IP bazlı hız sınırı varsayılanları: kova => [istek, saniye]; asıl değerler config/app.php 'hiz_siniri'. */
    private const DEFAULT_RATE_LIMITS = [
        'giris' => [20, 900],
        'kayit' => [5, 3600],
        'sifre_sifirlama' => [5, 3600],
        'rezervasyon' => [30, 3600],
    ];

    public function __construct(
        public readonly string $appName = 'EvOtel',
        public readonly string $timezone = 'Europe/Istanbul',
        public readonly string $dataDir = '',
        public readonly string $uploadDir = '',
        public readonly string $logFile = '',
        public readonly string $mailDir = '',
        public readonly string $viewsDir = '',
        public readonly int $sessionTimeoutMinutes = 60,
        public readonly int $holdMinutesInstant = 10,
        public readonly int $holdHoursApproval = 24,
        public readonly int $maxNights = 30,
        public readonly int $maxDaysAhead = 365,
        public readonly int $alternativeCount = 3,
        public readonly float $lockTimeoutSeconds = 5.0,
        public readonly int $lockRetries = 2,
        public readonly int $loginMaxAttempts = 5,
        public readonly int $loginLockMinutes = 15,
        public readonly int $passwordResetMinutes = 60,
        public readonly int $uploadMaxBytes = 2097152,
        public readonly int $perPage = 6,
        public readonly string $storage = 'json',
        public readonly string $dbHost = '127.0.0.1',
        public readonly int $dbPort = 3306,
        public readonly string $dbName = 'evotel',
        public readonly string $dbUser = 'root',
        public readonly string $dbPassword = '',
        public readonly string $backupDir = '',
        public readonly string $migrationsDir = '',
        public readonly string $mailDriver = 'dosya',
        public readonly bool $mailInbox = false,
        public readonly string $mailFrom = '',
        public readonly string $mailFromName = 'EvOtel',
        public readonly string $smtpHost = '',
        public readonly int $smtpPort = 587,
        public readonly string $smtpSecure = 'tls',
        public readonly string $smtpUser = '',
        public readonly string $smtpPassword = '',
        public readonly int $demoExtraProperties = 0,
        public readonly int $demoExtraCustomers = 0,
        public readonly int $demoExtraOwners = 0,
        public readonly int $demoHistoryDays = 300,
        public readonly int $demoFutureDays = 150,
        public readonly int $reportMaxDays = 731,
        public readonly int $analysisMinReservations = 3,
        public readonly int $analysisTopN = 10,
        public readonly int $analysisTrendMonths = 12,
        public readonly string $seedMemoryLimit = '1G',
        public readonly string $rateLimitDir = '',
        /** @var array<string, array{int, int}> kova => [en çok istek, pencere (sn)] */
        public readonly array $rateLimits = self::DEFAULT_RATE_LIMITS,
        public readonly int $logMaxBytes = 5242880,
        public readonly int $logMaxFiles = 5,
        public readonly int $logAlertWindowMinutes = 15,
        public readonly int $logAlertThreshold = 10,
        public readonly string $appUrl = 'http://localhost:8000',
        public readonly int $rateLimitMaxEntries = 10000,
        public readonly int $alternativeSearchDays = 60,
        public readonly int $photoMaxPerProperty = 12,
        public readonly int $seasonMinBp = -9000,
        public readonly int $percentMaxBp = 30000,
        public readonly int $priorityMin = 1,
        public readonly int $priorityMax = 100,
        public readonly int $longStayNightsMin = 2,
        public readonly int $longStayNightsMax = 30,
        public readonly int $longStayDiscountMaxBp = 9000,
        public readonly int $chargePercentMaxBp = 10000,
        public readonly string $sessionSameSite = 'Lax',
        public readonly int $csvMaxRows = 1000,
        public readonly int $csvMaxBytes = 524288,
        public readonly int $csvMaxErrors = 20,
    ) {
    }

    /**
     * app_url yalnızca köken (şema + sunucu + port) olmalıdır; klasör yolu View::url'in basePath'inden gelir.
     * Yol yazılmışsa atılır (WAMP'ta http://localhost/klasor/ yazılırsa bağlantıda yol iki kez çıkmaz).
     */
    public static function normalizeOrigin(string $url, string $fallback): string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array($parts['scheme'], ['http', 'https'], true)) {
            return rtrim($fallback, '/');
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * Sentetik örnek veri hacmi [ek ilan, ek müşteri, ek ilan sahibi]. Yalnızca MySQL deposunda üretilir;
     * JSON deposu el yapımı demo verisiyle olduğu gibi kalır ([0, 0, 0]).
     *
     * @return array{int, int, int}
     */
    public function demoExtraVolume(): array
    {
        if (!$this->usesMySql()) {
            return [0, 0, 0];
        }

        return [$this->demoExtraProperties, $this->demoExtraCustomers, $this->demoExtraOwners];
    }

    public function usesMySql(): bool
    {
        return $this->storage === 'mysql';
    }

    /** FR-04 e-postası gerçekten gönderilir mi (SMTP), yoksa simüle posta kutusuna mı yazılır (storage/mail)? */
    public function usesSmtp(): bool
    {
        return $this->mailDriver === 'smtp';
    }

    /**
     * 'hiz_siniri' => kova => [istek, saniye]. Anahtar yoksa varsayılanlar; geçersiz girdi atlanır, değerler en az 1.
     *
     * @return array<string, array{int, int}>
     */
    private static function parseRateLimits(mixed $raw): array
    {
        if (!is_array($raw)) {
            return self::DEFAULT_RATE_LIMITS;
        }
        $limits = [];
        foreach ($raw as $bucket => $pair) {
            if (is_string($bucket) && is_array($pair) && is_int($pair[0] ?? null) && is_int($pair[1] ?? null)) {
                $limits[$bucket] = [max(1, $pair[0]), max(1, $pair[1])];
            }
        }

        return $limits;
    }

    /** @param array<string, mixed> $config */
    public static function fromArray(array $config): self
    {
        $str = static fn (string $k, string $d): string => isset($config[$k]) && is_string($config[$k]) ? $config[$k] : $d;
        $int = static fn (string $k, int $d): int => isset($config[$k]) && is_int($config[$k]) ? $config[$k] : $d;
        $flt = static fn (string $k, float $d): float => isset($config[$k]) && is_numeric($config[$k]) ? (float) $config[$k] : $d;
        $bool = static fn (string $k, bool $d): bool => isset($config[$k]) && is_bool($config[$k]) ? $config[$k] : $d;
        $db = is_array($config['db'] ?? null) ? $config['db'] : [];
        $dbStr = static fn (string $k, string $d): string => isset($db[$k]) && is_string($db[$k]) ? $db[$k] : $d;
        $smtp = is_array($config['smtp'] ?? null) ? $config['smtp'] : [];
        $smtpStr = static fn (string $k, string $d): string => isset($smtp[$k]) && is_string($smtp[$k]) ? $smtp[$k] : $d;

        return new self(
            appName: $str('app_name', 'EvOtel'),
            timezone: $str('timezone', 'Europe/Istanbul'),
            dataDir: $str('data_dir', ''),
            uploadDir: $str('upload_dir', ''),
            logFile: $str('log_file', ''),
            mailDir: $str('mail_dir', ''),
            viewsDir: $str('views_dir', ''),
            sessionTimeoutMinutes: $int('session_timeout_minutes', 60),
            holdMinutesInstant: $int('hold_minutes_instant', 10),
            holdHoursApproval: $int('hold_hours_approval', 24),
            maxNights: $int('max_nights', 30),
            maxDaysAhead: $int('max_days_ahead', 365),
            alternativeCount: $int('alternative_count', 3),
            lockTimeoutSeconds: $flt('lock_timeout_seconds', 5.0),
            lockRetries: $int('lock_retries', 2),
            loginMaxAttempts: $int('login_max_attempts', 5),
            loginLockMinutes: $int('login_lock_minutes', 15),
            passwordResetMinutes: $int('password_reset_minutes', 60),
            uploadMaxBytes: $int('upload_max_bytes', 2097152),
            perPage: $int('per_page', 6),
            storage: $str('storage', 'json') === 'mysql' ? 'mysql' : 'json',
            dbHost: $dbStr('host', '127.0.0.1'),
            dbPort: isset($db['port']) && is_int($db['port']) ? $db['port'] : 3306,
            dbName: $dbStr('name', 'evotel'),
            dbUser: $dbStr('user', 'root'),
            dbPassword: $dbStr('password', ''),
            backupDir: $str('backup_dir', ''),
            migrationsDir: $str('migrations_dir', ''),
            mailDriver: $str('mail_driver', 'dosya') === 'smtp' ? 'smtp' : 'dosya',
            mailInbox: $bool('mail_inbox', false),
            mailFrom: $str('mail_from', ''),
            mailFromName: $str('mail_from_name', 'EvOtel'),
            smtpHost: $smtpStr('host', ''),
            smtpPort: isset($smtp['port']) && is_int($smtp['port']) ? $smtp['port'] : 587,
            smtpSecure: in_array($smtpStr('secure', 'tls'), ['tls', 'ssl', 'yok'], true) ? $smtpStr('secure', 'tls') : 'tls',
            smtpUser: $smtpStr('user', ''),
            smtpPassword: $smtpStr('password', ''),
            demoExtraProperties: max(0, $int('demo_ek_ilan', 0)),
            demoExtraCustomers: max(0, $int('demo_ek_musteri', 0)),
            demoExtraOwners: max(0, $int('demo_ek_ilan_sahibi', 0)),
            demoHistoryDays: max(30, $int('demo_gecmis_gun', 300)),
            demoFutureDays: max(30, $int('demo_gelecek_gun', 150)),
            reportMaxDays: max(1, $int('report_max_days', 731)),
            analysisMinReservations: max(1, $int('analiz_min_rezervasyon', 3)),
            analysisTopN: max(1, $int('analiz_ilk_n', 10)),
            analysisTrendMonths: max(1, $int('analiz_trend_ay', 12)),
            seedMemoryLimit: $str('seed_memory_limit', '1G'),
            rateLimitDir: $str('rate_limit_dir', ''),
            rateLimits: self::parseRateLimits($config['hiz_siniri'] ?? null),
            logMaxBytes: max(1, $int('log_max_bytes', 5242880)),
            logMaxFiles: max(1, $int('log_max_files', 5)),
            logAlertWindowMinutes: max(1, $int('log_uyari_pencere_dk', 15)),
            logAlertThreshold: max(1, $int('log_uyari_esik', 10)),
            appUrl: self::normalizeOrigin($str('app_url', 'http://localhost:8000'), 'http://localhost:8000'),
            rateLimitMaxEntries: max(1, $int('hiz_siniri_kova_tavan', 10000)),
            alternativeSearchDays: max(1, $int('alternative_search_days', 60)),
            photoMaxPerProperty: max(1, $int('photo_max_per_property', 12)),
            seasonMinBp: $int('fiyat_sezon_en_az_bp', -9000),
            percentMaxBp: max(1, $int('fiyat_yuzde_en_cok_bp', 30000)),
            priorityMin: $int('fiyat_oncelik_en_az', 1),
            priorityMax: $int('fiyat_oncelik_en_cok', 100),
            longStayNightsMin: max(2, $int('fiyat_uzun_gece_en_az', 2)),
            longStayNightsMax: max(2, $int('fiyat_uzun_gece_en_cok', 30)),
            longStayDiscountMaxBp: max(1, $int('fiyat_indirim_en_cok_bp', 9000)),
            chargePercentMaxBp: max(1, $int('fiyat_ucret_yuzde_en_cok_bp', 10000)),
            sessionSameSite: $str('session_samesite', 'Lax') === 'Strict' ? 'Strict' : 'Lax',
            csvMaxRows: max(1, $int('csv_max_rows', 1000)),
            csvMaxBytes: max(1, $int('csv_max_bytes', 524288)),
            csvMaxErrors: max(1, $int('csv_max_errors', 20)),
        );
    }
}
