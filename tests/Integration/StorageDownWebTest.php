<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Core\Kernel;
use App\Core\Request;
use App\Support\FrozenClock;
use App\Support\Settings;
use PHPUnit\Framework\TestCase;
use Tests\Support\AppTestCase;

/** MySQL varsayılan depo olduğundan: sunucu kapalıyken kullanıcı 500 değil, anlaşılır 503 sayfası görür. */
final class StorageDownWebTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'evotel-down-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/data', 0777, true);
    }

    protected function tearDown(): void
    {
        AppTestCase::removeDirectory($this->dir);
    }

    public function testUnreachableMySqlGivesReadable503Page(): void
    {
        $settings = new Settings(
            dataDir: $this->dir . '/data',
            uploadDir: $this->dir . '/uploads',
            logFile: $this->dir . '/app.log',
            mailDir: $this->dir . '/mail',
            viewsDir: dirname(__DIR__, 2) . '/views',
            storage: 'mysql',
            dbPort: 1, // dinleyen yok
            backupDir: $this->dir . '/backups',
            migrationsDir: dirname(__DIR__, 2) . '/database/migrations',
        );
        $kernel = new Kernel(new Container($settings, new FrozenClock('2026-11-01 10:00:00')));

        foreach (['/', '/ara', '/ilan/1'] as $path) {
            $response = $kernel->handle(new Request('GET', $path, [], [], [], ['REMOTE_ADDR' => '127.0.0.1']));
            self::assertSame(503, $response->status, $path);
            self::assertStringContainsString('Veri deposuna ulaşılamıyor', $response->body, $path);
            self::assertStringNotContainsString('PDOException', $response->body);
        }
    }
}
