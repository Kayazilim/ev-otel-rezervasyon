<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Role;
use App\Support\Logger;
use App\Support\Settings;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;
use Tests\Support\TestSettings;

/** NFR-10, OWASP A09: günlük döndürme ve yöneticilere olay uyarısı (docs/guvenlik.md #48). */
#[Group('NFR-10')]
final class LogRotationAndAlertTest extends AppTestCase
{
    protected function settings(): Settings
    {
        return TestSettings::create($this->dir, $this->dir . '/logs/app.log');
    }

    private function logPath(): string
    {
        return $this->dir . '/logs/app.log';
    }

    private function errors(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->c->logger()->error('deneme_hatasi', ['sira' => $i]);
        }
    }

    private function adminNotificationCount(int $adminId): int
    {
        return $this->c->notificationService()->unreadCount($adminId);
    }

    public function testRotatesBySizeAndDeletesTheOldestFile(): void
    {
        $logger = new Logger($this->logPath(), $this->clock, 200, 3);
        for ($i = 1; $i <= 40; $i++) {
            $logger->info('olay_' . $i, ['dolgu' => str_repeat('x', 60)]);
        }

        self::assertFileExists($this->logPath());
        self::assertFileExists($this->logPath() . '.1');
        self::assertFileExists($this->logPath() . '.2');
        self::assertFileExists($this->logPath() . '.3');
        self::assertFileDoesNotExist($this->logPath() . '.4', 'En çok log_max_files kadar eski dosya tutulur');
        $all = (string) file_get_contents($this->logPath())
            . (string) file_get_contents($this->logPath() . '.1')
            . (string) file_get_contents($this->logPath() . '.2')
            . (string) file_get_contents($this->logPath() . '.3');
        self::assertStringContainsString('olay_40', $all, 'En yeni kayıt kaybolmaz');
        self::assertStringNotContainsString('olay_1 ', $all, 'En eski kayıt silinen dosyayla gider');
        self::assertLessThan(200 + 200, (int) filesize($this->logPath()), 'Güncel dosya sınırı çok aşmaz');
    }

    public function testFailedRotationDoesNotShiftOrDeleteOlderFiles(): void
    {
        $logger = new Logger($this->logPath(), $this->clock, 100, 3);
        is_dir(dirname($this->logPath())) || mkdir(dirname($this->logPath()), 0775, true);
        file_put_contents($this->logPath() . '.1', 'eski-1');
        file_put_contents($this->logPath() . '.2', 'eski-2');
        file_put_contents($this->logPath(), str_repeat('x', 150));
        mkdir($this->logPath() . '.donuyor'); // kenara alma (rename) başarısız olsun (Windows'ta açık dosyayı taklit eder)
        $logger->info('yeni_olay');

        self::assertSame('eski-1', file_get_contents($this->logPath() . '.1'), 'zincir kaydırılmaz');
        self::assertSame('eski-2', file_get_contents($this->logPath() . '.2'));
    }

    public function testNoRotationBelowTheLimit(): void
    {
        $logger = new Logger($this->logPath(), $this->clock, 100000, 3);
        $logger->info('kucuk');
        self::assertFileDoesNotExist($this->logPath() . '.1');
    }

    public function testErrorsAboveThresholdNotifyEveryActiveAdminOnce(): void
    {
        $admin = $this->user(Role::Yonetici, 'yonetici.log@test.local');
        $customer = $this->user(Role::Musteri, 'musteri.log@test.local');
        $this->errors(11); // eşik 10

        self::assertSame(1, $this->c->logAlertService()->check());
        self::assertSame(1, $this->adminNotificationCount((int) $admin->id));
        self::assertSame(0, $this->adminNotificationCount((int) $customer->id));

        $items = $this->c->notificationService()->listForUser((int) $admin->id, 1, 10)->items;
        self::assertStringContainsString('11', $items[0]->message);
        self::assertStringNotContainsString('test.local', $items[0]->message, 'Bildirimde kişisel veri yok');
    }

    public function testNoNotificationAtOrBelowThreshold(): void
    {
        $admin = $this->user(Role::Yonetici, 'yonetici.log@test.local');
        $this->errors(10);

        self::assertSame(0, $this->c->logAlertService()->check());
        self::assertSame(0, $this->adminNotificationCount((int) $admin->id));
    }

    public function testNoDuplicateNotificationInTheSameWindowButAgainAfterIt(): void
    {
        $admin = $this->user(Role::Yonetici, 'yonetici.log@test.local');
        $this->errors(11);
        self::assertSame(1, $this->c->logAlertService()->check());

        $this->clock->advance('+2 minutes');
        $this->errors(5);
        self::assertSame(0, $this->c->logAlertService()->check(), 'Aynı pencerede ikinci bildirim yok');
        self::assertSame(1, $this->adminNotificationCount((int) $admin->id));

        $this->clock->advance('+20 minutes'); // pencere (15 dk) geçti, eski hatalar pencereden çıktı
        self::assertSame(0, $this->c->logAlertService()->check(), 'Eski hatalar yeni uyarı üretmez');
        $this->errors(11);
        self::assertSame(1, $this->c->logAlertService()->check(), 'Yeni olay yeni bildirim üretir');
        self::assertSame(2, $this->adminNotificationCount((int) $admin->id));
    }

    public function testOldErrorsOutsideTheWindowAreNotCounted(): void
    {
        $admin = $this->user(Role::Yonetici, 'yonetici.log@test.local');
        $this->errors(11);
        $this->clock->advance('+16 minutes');

        self::assertSame(0, $this->c->logAlertService()->check());
        self::assertSame(0, $this->adminNotificationCount((int) $admin->id));
    }
}
