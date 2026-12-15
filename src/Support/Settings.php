<?php

declare(strict_types=1);

namespace App\Support;

/**
 * config/app.php değerlerinin tip güvenli hâli. Servisler bu nesneyi alır.
 */
final class Settings
{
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
    ) {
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
        );
    }
}
