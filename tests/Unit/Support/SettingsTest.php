<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Core\Container;
use App\Support\Settings;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** SRS'teki sayısal kararlar tek yerde (config/app.php) ve SRS ile birebir aynıdır (SRS 11.4, risk R12). */
final class SettingsTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function config(): array
    {
        return require __DIR__ . '/../../../config/app.php';
    }

    #[Group('BR-14')]
    #[Group('BR-15')]
    #[Group('NFR-13')]
    #[Group('NFR-15')]
    #[Group('NFR-19')]
    #[Group('FR-04')]
    #[Group('FR-36')]
    public function testConfiguredNumbersMatchTheSrs(): void
    {
        $s = Settings::fromArray(self::config());

        self::assertSame([10, 24], [$s->holdMinutesInstant, $s->holdHoursApproval], 'BR-15: anında 10 dk, onaylı 24 saat');
        self::assertSame([30, 365], [$s->maxNights, $s->maxDaysAhead], 'BR-14: en çok 30 gece, en çok 365 gün ileri');
        self::assertSame([5.0, 2], [$s->lockTimeoutSeconds, $s->lockRetries], 'NFR-13 / SRS 4.5: 5 sn kilit, 2 yeniden deneme');
        self::assertSame([5, 15], [$s->loginMaxAttempts, $s->loginLockMinutes], 'NFR-15: 5 hatalı giriş, 15 dk kısıt');
        self::assertSame(60, $s->passwordResetMinutes, 'FR-04: jeton 60 dk geçerli');
        self::assertSame(2 * 1024 * 1024, $s->uploadMaxBytes, 'NFR-19: en çok 2 MB');
        self::assertSame(3, $s->alternativeCount, 'FR-36: en çok 3 alternatif');
        self::assertSame('Lax', $s->sessionSameSite, 'NFR-15: oturum çerezi SameSite=Lax');
    }

    #[Group('FR-36')]
    #[Group('FR-43')]
    public function testHardcodedLimitsComeFromConfig(): void
    {
        $s = Settings::fromArray(self::config());
        self::assertSame([60, 12], [$s->alternativeSearchDays, $s->photoMaxPerProperty]);
        self::assertSame([-9000, 30000, 1, 100], [$s->seasonMinBp, $s->percentMaxBp, $s->priorityMin, $s->priorityMax]);
        self::assertSame([2, 30, 9000, 10000], [$s->longStayNightsMin, $s->longStayNightsMax, $s->longStayDiscountMaxBp, $s->chargePercentMaxBp]);
        self::assertSame([1000, 524288, 20], [$s->csvMaxRows, $s->csvMaxBytes, $s->csvMaxErrors], 'FR-22: CSV sınırları config/app.php\'den');
        self::assertSame(60, Settings::fromArray([])->alternativeSearchDays, 'anahtar yoksa varsayılan');
    }

    #[Group('NFR-15')]
    public function testRateLimitSettingsComeFromConfig(): void
    {
        $s = Settings::fromArray(self::config());
        self::assertSame(['giris' => [20, 900], 'kayit' => [5, 3600], 'sifre_sifirlama' => [5, 3600], 'rezervasyon' => [30, 3600]], $s->rateLimits);
        self::assertSame($s->rateLimits, Settings::fromArray([])->rateLimits, 'anahtar yoksa varsayılanlar');
        self::assertSame(['giris' => [1, 1]], Settings::fromArray(['hiz_siniri' => ['giris' => [0, -5], 'bozuk' => 'x']])->rateLimits, 'en az 1; geçersiz atlanır');
    }

    public function testAppUrlKeepsOnlyTheOriginAndFallsBackWhenInvalid(): void
    {
        self::assertSame('http://localhost', Settings::fromArray(['app_url' => 'http://localhost/ev-otel/public/'])->appUrl, 'yol atılır');
        self::assertSame('https://evotel.ornek.com:8443', Settings::fromArray(['app_url' => 'https://evotel.ornek.com:8443/x'])->appUrl);
        self::assertSame('http://localhost:8000', Settings::fromArray(['app_url' => 'javascript:alert(1)'])->appUrl, 'geçersiz şema: varsayılan');
        self::assertSame('http://localhost:8000', Settings::fromArray([])->appUrl);
        self::assertSame(10000, Settings::fromArray(self::config())->rateLimitMaxEntries);
    }

    #[Group('FR-47')]
    public function testAnalysisAndSeedSettingsComeFromConfig(): void
    {
        $s = Settings::fromArray(self::config());
        self::assertSame([3, 10, 12, 731], [$s->analysisMinReservations, $s->analysisTopN, $s->analysisTrendMonths, $s->reportMaxDays]);
        self::assertSame('1G', $s->seedMemoryLimit);
        self::assertSame('1G', Settings::fromArray([])->seedMemoryLimit);
        self::assertSame(1, Settings::fromArray(['analiz_ilk_n' => 0])->analysisTopN, 'en az 1');
    }

    #[Group('NFR-10')]
    public function testLogRotationAndAlertSettingsComeFromConfig(): void
    {
        $s = Settings::fromArray(self::config());
        self::assertSame([5 * 1024 * 1024, 5, 15, 10], [$s->logMaxBytes, $s->logMaxFiles, $s->logAlertWindowMinutes, $s->logAlertThreshold]);
        self::assertSame(1, Settings::fromArray(['log_max_files' => 0])->logMaxFiles, 'en az 1');
    }

    #[Group('NFR-17')]
    public function testServerTimezoneIsIstanbul(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            $container = Container::fromConfig(self::config());

            self::assertSame('Europe/Istanbul', date_default_timezone_get());
            self::assertSame('Europe/Istanbul', $container->clock->now()->getTimezone()->getName());
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testDataIsInMySqlByDefaultAndJsonIsSelectableExplicitly(): void
    {
        // Final aşaması kuralı: uygulamanın varsayılan veri deposu MySQL'dir; JSON EVOTEL_STORAGE=json ile seçilir.
        if (getenv('EVOTEL_STORAGE') !== false && getenv('EVOTEL_STORAGE') !== '') {
            self::markTestSkipped('EVOTEL_STORAGE ortam değişkeni tanımlı.');
        }
        // config/yerel.php (git'e girmez) varsa app.php'nin üstüne yazar; beklenti "varsayılan + yerel.php" olarak hesaplanır.
        $yerelDosya = __DIR__ . '/../../../config/yerel.php';
        $yerel = is_file($yerelDosya) ? (array) (static fn (string $dosya): mixed => require $dosya)($yerelDosya) : [];
        $beklenen = array_replace_recursive(
            ['storage' => 'mysql', 'db' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'evotel', 'user' => 'root', 'password' => '']],
            array_intersect_key($yerel, ['storage' => 1, 'db' => 1]),
        );
        $settings = Settings::fromArray(self::config());
        self::assertSame($beklenen['storage'], $settings->storage);
        self::assertSame($beklenen['storage'] === 'mysql', $settings->usesMySql());
        // Ders ayarı: root, boş şifre, 3306, evotel. Ortamdan verilen bağlantı değerleri geçici olarak kaldırılır.
        $saklanan = [];
        foreach (['EVOTEL_DB_HOST', 'EVOTEL_DB_PORT', 'EVOTEL_DB_NAME', 'EVOTEL_DB_USER', 'EVOTEL_DB_PASSWORD'] as $ad) {
            $saklanan[$ad] = getenv($ad);
            putenv($ad);
        }
        try {
            $varsayilan = Settings::fromArray(self::config());
            self::assertSame(
                [$beklenen['db']['host'], (int) $beklenen['db']['port'], $beklenen['db']['name'], $beklenen['db']['user'], $beklenen['db']['password']],
                [$varsayilan->dbHost, $varsayilan->dbPort, $varsayilan->dbName, $varsayilan->dbUser, $varsayilan->dbPassword],
            );
        } finally {
            foreach ($saklanan as $ad => $deger) {
                putenv($deger === false ? $ad : $ad . '=' . $deger);
            }
        }
        self::assertStringEndsWith('storage/data', str_replace('\\', '/', $settings->dataDir), 'JSON klasörü yedek olarak durur');

        putenv('EVOTEL_STORAGE=json');
        try {
            self::assertSame('json', Settings::fromArray(self::config())->storage);
        } finally {
            putenv('EVOTEL_STORAGE');
        }
        self::assertSame('json', Settings::fromArray(['storage' => 'bilinmeyen'])->storage, 'Geçersiz değer JSON\'a düşer');
    }

    /** Örnek veri aralığı config/app.php'den gelir (yaklaşık 3 yıl geçmiş); ayar yoksa küçük varsayılan, çok küçük değer 30 güne yükseltilir. */
    #[Group('NFR-21')]
    public function testDemoDataWindowComesFromConfigWithSafeDefaults(): void
    {
        $s = Settings::fromArray(self::config());
        self::assertGreaterThanOrEqual(1000, $s->demoHistoryDays, 'Yaklaşık 3 yıllık geçmiş');
        self::assertGreaterThanOrEqual(150, $s->demoFutureDays);

        $defaults = Settings::fromArray([]);
        self::assertSame([300, 150], [$defaults->demoHistoryDays, $defaults->demoFutureDays]);
        $tiny = Settings::fromArray(['demo_gecmis_gun' => 1, 'demo_gelecek_gun' => -5]);
        self::assertSame([30, 30], [$tiny->demoHistoryDays, $tiny->demoFutureDays]);
    }

    #[Group('FR-04')]
    public function testMailIsSimulatedUnlessSmtpIsChosenExplicitly(): void
    {
        $defaults = Settings::fromArray([]);
        self::assertFalse($defaults->usesSmtp(), 'Varsayılan: simüle posta kutusu (storage/mail)');
        self::assertFalse($defaults->mailInbox, 'Posta kutusu sayfası yalnızca ayarla açılır');
        self::assertSame('dosya', Settings::fromArray(['mail_driver' => 'pop3'])->mailDriver, 'Geçersiz değer simüleye düşer');

        $smtp = Settings::fromArray([
            'mail_driver' => 'smtp',
            'mail_inbox' => true,
            'smtp' => ['host' => 'smtp.ornek.test', 'port' => 465, 'secure' => 'ssl', 'user' => 'kullanici@ornek.test', 'password' => 'gizli'],
        ]);
        self::assertTrue($smtp->usesSmtp());
        self::assertTrue($smtp->mailInbox);
        self::assertSame(['smtp.ornek.test', 465, 'ssl', 'kullanici@ornek.test'], [$smtp->smtpHost, $smtp->smtpPort, $smtp->smtpSecure, $smtp->smtpUser]);
        self::assertSame('tls', Settings::fromArray(['smtp' => ['secure' => 'bilinmeyen']])->smtpSecure, 'Geçersiz güvenlik ayarı STARTTLS\'e düşer');
    }
}
