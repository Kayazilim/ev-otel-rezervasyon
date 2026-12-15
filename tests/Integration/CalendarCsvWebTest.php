<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Container;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;

/** FR-22 genişletmesi, web katmanı: CSRF (419), rol (403), PRG, 422 hata listesi, örnek CSV indirme. */
final class CalendarCsvWebTest extends AppTestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->kernel = new Kernel($this->c);
        $this->kernel->handle(new Request('GET', '/')); // örnek veriyi yükle
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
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

    /** @param array<string, mixed> $files */
    private function postCsv(array $files, bool $withCsrf = true): Response
    {
        $post = $withCsrf ? ['_csrf' => $_SESSION['_csrf'] ?? ''] : [];

        return $this->kernel->handle(new Request('POST', '/panel/takvim/csv', [], $post, ['csv' => $files]));
    }

    /** @return array<string, mixed> */
    private function csvFile(string $content): array
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($tmp, $content);

        return ['name' => 'takvim.csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
    }

    private function hostUnitId(): int
    {
        $host = $this->c->users()->findByEmail('ayse@evotel.test');
        self::assertNotNull($host);
        $property = array_values(array_filter($this->c->properties()->all(), static fn ($p): bool => $p->ownerId === $host->id))[0];

        return (int) $this->c->units()->findByProperty((int) $property->id)[0]->id;
    }

    #[Group('FR-22')]
    #[Group('NFR-14')]
    public function testPostWithoutCsrfIs419(): void
    {
        $this->loginAs('ayse@evotel.test');

        self::assertSame(419, $this->postCsv($this->csvFile("birim,tarih,durum,ozel_fiyat\n"), false)->status);
    }

    #[Group('FR-22')]
    #[Group('FR-05')]
    public function testCustomerGets403ForImportAndSample(): void
    {
        $this->loginAs('ali@evotel.test');
        $this->kernel->handle(new Request('GET', '/panel/takvim')); // oturum jetonu
        self::assertSame(403, $this->postCsv($this->csvFile("birim,tarih,durum,ozel_fiyat\n"))->status);
        self::assertSame(403, $this->kernel->handle(new Request('GET', '/panel/takvim/csv-ornek'))->status);
    }

    #[Group('FR-22')]
    public function testSuccessfulUploadRedirectsWithFlashAndWrites(): void
    {
        $this->loginAs('ayse@evotel.test');
        $this->kernel->handle(new Request('GET', '/panel/takvim'));
        $unit = $this->hostUnitId();

        $response = $this->postCsv($this->csvFile("birim;tarih;durum;ozel_fiyat\n{$unit};2026-12-20;acik;\"1.500,00\"\n"));

        self::assertSame(303, $response->status);
        self::assertStringStartsWith('/panel/takvim', $response->headers['Location'] ?? '');
        $page = $this->kernel->handle(new Request('GET', '/panel/takvim', ['birim' => (string) $unit, 'ay' => '2026-12']));
        self::assertStringContainsString('1 satır içe aktarıldı.', $page->body);
        self::assertSame(150000, $this->c->calendar()->findForUnit($unit, $this->d('2026-12-20'), $this->d('2026-12-21'))['2026-12-20']->specialPrice);
    }

    #[Group('FR-22')]
    public function testBadFileGives422WithRowErrorsAndEscapes(): void
    {
        $this->loginAs('ayse@evotel.test');
        $this->kernel->handle(new Request('GET', '/panel/takvim'));
        $unit = $this->hostUnitId();

        $response = $this->postCsv($this->csvFile("birim,tarih,durum,ozel_fiyat\n{$unit},2026-12-20,acik,\n{$unit},bozuk<b>,acik,\n"));

        self::assertSame(422, $response->status);
        self::assertStringContainsString('3. satır', $response->body);
        self::assertStringNotContainsString('<b>', $response->body);
        self::assertSame([], $this->c->calendar()->findForUnit($unit, $this->d('2026-12-01'), $this->d('2027-01-01')), 'Hepsi-ya-hiç');
        self::assertSame(422, $this->postCsv([])->status, 'Dosya seçilmedi');
    }

    #[Group('FR-22')]
    public function testSampleCsvDownloadHasHeaderAndOwnUnits(): void
    {
        $this->loginAs('ayse@evotel.test');
        $response = $this->kernel->handle(new Request('GET', '/panel/takvim/csv-ornek'));

        self::assertSame(200, $response->status);
        self::assertStringStartsWith('text/csv', $response->headers['Content-Type'] ?? '');
        self::assertStringContainsString('birim;tarih;durum;ozel_fiyat', $response->body);
        self::assertStringContainsString($this->hostUnitId() . ';', $response->body);
        $page = $this->kernel->handle(new Request('GET', '/panel/takvim'));
        self::assertStringContainsString('/panel/takvim/csv-ornek', $page->body);
        self::assertStringContainsString('enctype="multipart/form-data"', $page->body);
    }
}
