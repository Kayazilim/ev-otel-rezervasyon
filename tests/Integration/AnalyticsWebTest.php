<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;

/**
 * Yönetici rapor sayfasındaki gelişmiş analizler (FR-30, BR-30): yalnızca yönetici görür, başlıklar sayfada bulunur.
 */
#[Group('FR-30')]
#[Group('BR-30')]
#[Group('FR-47')]
final class AnalyticsWebTest extends AppTestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->kernel = new Kernel($this->c);
        $this->get('/'); // örnek veriyi yükle
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    /** @param array<string, mixed> $query */
    private function get(string $path, array $query = []): Response
    {
        return $this->kernel->handle(new Request('GET', $path, $query));
    }

    private function loginAs(string $email): void
    {
        $user = $this->c->users()->findByEmail($email);
        self::assertNotNull($user);
        $_SESSION['user_id'] = $user->id;
        $_SESSION['_last_activity'] = $this->clock->now()->getTimestamp();
        $this->c = new Container($this->settings(), $this->clock);
        $this->kernel = new Kernel($this->c);
    }

    public function testAdminReportShowsAllFourAnalyses(): void
    {
        $this->loginAs('yonetici@evotel.test');
        $response = $this->get('/yonetim/rapor', ['baslangic' => '2026-01-01', 'bitis' => '2026-12-31']);

        self::assertSame(200, $response->status);
        foreach (['Gelişmiş analizler', 'Şehir bazlı performans', 'Aylık trend', 'İptal ve ret oranı en yüksek ilanlar', 'Müşteri segmenti'] as $heading) {
            self::assertStringContainsString($heading, $response->body, $heading);
        }
        self::assertStringNotContainsString('@evotel.test', $response->body, 'müşteri e-postası analizde gösterilmez');
    }

    public function testCustomerAndHostCannotOpenAdminReport(): void
    {
        $this->loginAs('ali@evotel.test');
        self::assertSame(403, $this->get('/yonetim/rapor')->status);

        $this->loginAs('ayse@evotel.test');
        self::assertSame(403, $this->get('/yonetim/rapor')->status);
        $own = $this->get('/panel/rapor');
        self::assertSame(200, $own->status);
        self::assertStringNotContainsString('Gelişmiş analizler', $own->body, 'ilan sahibi raporunda analiz yok');
    }
}
