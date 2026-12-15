<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Exception\ValidationException;
use App\Model\BookableUnit;
use App\Model\Role;
use App\Model\User;
use App\Service\CalendarImportService;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;

/** FR-22 genişletmesi: takvim istisnalarının CSV ile toplu içe aktarılması (servis katmanı, JSON depo). */
final class CalendarCsvImportTest extends AppTestCase
{
    private User $host;
    private BookableUnit $unit;
    private BookableUnit $foreignUnit;
    private CalendarImportService $import;

    protected function setUp(): void
    {
        parent::setUp();
        $this->host = $this->user(Role::IlanSahibi);
        $this->unit = $this->unit((int) $this->property((int) $this->host->id)->id, 1000, 2);
        $otherHost = $this->user(Role::IlanSahibi);
        $this->foreignUnit = $this->unit((int) $this->property((int) $otherHost->id)->id, 1000, 2);
        $this->import = $this->c->calendarImportService();
    }

    private function entries(): string
    {
        return is_file($this->dir . '/data/calendar_entries.json') ? $this->rawTable('calendar_entries') : '';
    }

    /** @return array<string, string> satır hataları */
    private function errorsOf(string $csv): array
    {
        try {
            $this->import->import((int) $this->host->id, $csv);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        self::fail('ValidationException bekleniyordu');
    }

    #[Group('FR-22')]
    public function testValidCsvWritesEntriesAndUpdatesExisting(): void
    {
        $id = $this->unit->id;
        $count = $this->import->import((int) $this->host->id, "birim,tarih,durum,ozel_fiyat\n{$id},2026-11-10,kapali,\n{$id},2026-11-11,acik,1234.50\n");

        self::assertSame(2, $count);
        $found = $this->c->calendar()->findForUnit((int) $id, $this->d('2026-11-10'), $this->d('2026-11-12'));
        self::assertSame('kapali', $found['2026-11-10']->status->value);
        self::assertSame(123450, $found['2026-11-11']->specialPrice);

        $this->import->import((int) $this->host->id, "birim,tarih,durum,ozel_fiyat\n{$id},2026-11-10,acik,900\n");
        $found = $this->c->calendar()->findForUnit((int) $id, $this->d('2026-11-10'), $this->d('2026-11-12'));
        self::assertSame(90000, $found['2026-11-10']->specialPrice, 'Mevcut kayıt güncellenir (UNIQUE unit_id,date)');
        self::assertCount(2, $found);
    }

    #[Group('FR-22')]
    public function testBomSemicolonAndTurkishMoneyFormat(): void
    {
        $id = $this->unit->id;
        $csv = "\xEF\xBB\xBFbirim;tarih;durum;ozel_fiyat\r\n{$id};2026-11-10;ACIK;\"1.234,50\"\r\n\r\n{$id};2026-11-11;acik;99,9\r\n";

        self::assertSame(2, $this->import->import((int) $this->host->id, $csv));
        $found = $this->c->calendar()->findForUnit((int) $id, $this->d('2026-11-10'), $this->d('2026-11-12'));
        self::assertSame(123450, $found['2026-11-10']->specialPrice);
        self::assertSame(9990, $found['2026-11-11']->specialPrice);
    }

    #[Group('FR-22')]
    public function testOneBadRowWritesNothingAndReportsLineNumbers(): void
    {
        $id = $this->unit->id;
        $before = $this->entries();
        $errors = $this->errorsOf("birim,tarih,durum,ozel_fiyat\n{$id},2026-11-10,kapali,\n{$id},2026-13-40,acik,\n{$id},2026-11-12,belki,\n{$id},2026-11-13,acik,abc\n");

        self::assertSame(['satir3', 'satir4', 'satir5'], array_keys($errors));
        self::assertStringStartsWith('3. satır', $errors['satir3']);
        self::assertSame($before, $this->entries(), 'Hepsi-ya-hiç: geçerli satırlar da yazılmaz');
    }

    #[Group('FR-22')]
    public function testRowRejectedByCalendarRulesRollsBackEarlierRows(): void
    {
        $id = $this->unit->id;
        $this->book((int) $this->user()->id, $this->unit, '2026-11-20', '2026-11-22');
        $before = $this->entries();

        $errors = $this->errorsOf("birim,tarih,durum,ozel_fiyat\n{$id},2026-11-10,kapali,\n{$id},2026-11-20,kapali,\n");

        self::assertSame(['satir3'], array_keys($errors));
        self::assertStringContainsString('rezervasyon', $errors['satir3'], 'BR-22 kuralı servisten gelir');
        self::assertSame($before, $this->entries());
    }

    #[Group('FR-22')]
    #[Group('BR-08')]
    public function testForeignOrUnknownUnitIsRejectedWithSameMessage(): void
    {
        $before = $this->entries();
        $errors = $this->errorsOf("birim,tarih,durum,ozel_fiyat\n{$this->foreignUnit->id},2026-11-10,kapali,\n99999,2026-11-10,kapali,\n");

        self::assertSame(['satir2', 'satir3'], array_keys($errors));
        self::assertSame(substr($errors['satir2'], 3), substr($errors['satir3'], 3), 'Sahiplik bilgisi sızdırılmaz');
        self::assertSame($before, $this->entries());
    }

    #[Group('FR-22')]
    public function testPastAndBeyondYearLimitDatesAndNonPositivePriceAreRejected(): void
    {
        $id = $this->unit->id;
        $errors = $this->errorsOf("birim,tarih,durum,ozel_fiyat\n{$id},2026-10-31,acik,\n{$id},2028-01-01,acik,\n{$id},2026-11-10,acik,0\n");

        self::assertSame(['satir2', 'satir3', 'satir4'], array_keys($errors));
    }

    #[Group('FR-22')]
    public function testDuplicateUnitDateInFileIsRejected(): void
    {
        $id = $this->unit->id;
        $errors = $this->errorsOf("birim,tarih,durum,ozel_fiyat\n{$id},2026-11-10,acik,\n{$id},2026-11-10,kapali,\n");

        self::assertSame(['satir3'], array_keys($errors));
        self::assertStringContainsString('2. satırda', $errors['satir3']);
    }

    #[Group('FR-22')]
    public function testRowLimitHeaderAndEmptyFileAreRejected(): void
    {
        $id = $this->unit->id;
        $max = $this->settings()->csvMaxRows;
        $rows = '';
        for ($i = 0; $i <= $max; $i++) {
            $rows .= "{$id},2026-11-10,acik,\n";
        }
        self::assertStringContainsString((string) $max, $this->errorsOf("birim,tarih,durum,ozel_fiyat\n" . $rows)['csv']);
        self::assertArrayHasKey('csv', $this->errorsOf("unit,date\n{$id},2026-11-10\n"));
        self::assertArrayHasKey('csv', $this->errorsOf("birim,tarih,durum,ozel_fiyat\n"));
        self::assertArrayHasKey('csv', $this->errorsOf(''));
    }

    #[Group('FR-22')]
    public function testShownErrorsAreLimited(): void
    {
        $limit = $this->settings()->csvMaxErrors;
        $rows = '';
        for ($i = 0; $i < $limit + 5; $i++) {
            $rows .= "x,2026-11-10,acik,\n";
        }
        $errors = $this->errorsOf("birim,tarih,durum,ozel_fiyat\n" . $rows);

        self::assertCount($limit + 1, $errors);
        self::assertStringContainsString('5 hata daha', $errors['csv_fazla']);
    }

    #[Group('FR-22')]
    public function testUploadRejectsWrongExtensionEmptyAndOversizeFiles(): void
    {
        $id = $this->unit->id;
        $ok = $this->upload("birim,tarih,durum,ozel_fiyat\n{$id},2026-11-10,kapali,\n");
        self::assertSame(1, $this->import->importUpload((int) $this->host->id, $ok));

        $badExt = $this->upload("birim,tarih,durum,ozel_fiyat\n", 'takvim.exe');
        $big = $this->upload(str_repeat('a', $this->settings()->csvMaxBytes + 1));
        $binary = $this->upload("\x89PNG\r\n\x1a\n" . str_repeat("\0", 64));
        foreach ([$badExt, $big, $binary, [], ['error' => UPLOAD_ERR_NO_FILE]] as $file) {
            try {
                $this->import->importUpload((int) $this->host->id, $file);
                self::fail('Reddedilmeliydi');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('csv', $e->errors());
            }
        }
    }

    #[Group('FR-22')]
    public function testSampleRowsUseOwnersRealUnits(): void
    {
        $rows = $this->import->sampleRows((int) $this->host->id);

        self::assertSame(CalendarImportService::HEADER, $rows[0]);
        self::assertSame((string) $this->unit->id, $rows[1][0]);
        $this->import->import((int) $this->host->id, implode("\n", array_map(static fn (array $r): string => implode(';', $r), $rows)));
    }

    /** @return array<string, mixed> */
    private function upload(string $content, string $name = 'takvim.csv'): array
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($tmp, $content);

        return ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
    }
}
