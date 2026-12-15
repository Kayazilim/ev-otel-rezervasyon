<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Model\BookingMode;
use App\Model\CancellationPolicy;
use App\Model\Payment;
use App\Model\PaymentStatus;
use App\Model\Property;
use App\Model\PropertyStatus;
use App\Model\PropertyType;
use App\Model\Reservation;
use App\Model\ReservationStatus;
use App\Model\Role;
use App\Repository\MySql\MySqlDatabase;
use App\Repository\MySql\MySqlPropertyRepository;
use App\Repository\MySql\MySqlReservationRepository;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;
use Tests\Support\RecordingMySqlDatabase;

/**
 * VT-05 (JOIN'li rapor sorgusu) ve VT-06 (indeks kullanımı, EXPLAIN) denetimleri. Yalnızca MySQL ile koşar:
 *   EVOTEL_TEST_STORAGE=mysql vendor/bin/phpunit tests/Integration/MySql/MySqlQueryIndexTest.php
 *
 * EXPLAIN testlerinde sorgu metni kopyalanmaz: depo sınıfı, SQL'i çalıştıran MySqlDatabase'in kaydedici alt sınıfıyla
 * kurulur; depo metodu çağrılınca gerçekten çalıştırılan SQL ve parametreler yakalanıp EXPLAIN'e verilir (tek kaynak).
 * Depo metodu olmayan tek sorgu (gece benzersizlik araması) docs/veritabani.md bölüm 5.4'teki sorguyla aynıdır.
 */
#[Group('mysql')]
final class MySqlQueryIndexTest extends AppTestCase
{
    private const MIGRATIONS = ['001_kullanicilar.sql', '002_ilanlar.sql', '003_rezervasyonlar.sql', '004_etkilesim.sql', '005_gelismis.sql', '006_analiz_indeksleri.sql'];

    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        if (!$this->usesMySql()) {
            self::markTestSkipped('MySQL testleri için: composer test:mysql (EVOTEL_TEST_STORAGE=mysql).');
        }
        $this->customerId = (int) $this->user()->id;
    }

    // ---------------------------------------------------------------- VT-06: EXPLAIN

    #[Group('VT-06')]
    #[Group('BR-11')]
    #[Group('BR-12')]
    #[Group('NFR-11')]
    public function testFindOverlappingUsesTheOverlapIndex(): void
    {
        $this->seedLargeDataset();
        $rec = $this->recorder();
        $repo = new MySqlReservationRepository($rec);

        $repo->findOverlapping(7, $this->range('2026-06-01', '2026-06-10')); // MySqlReservationRepository::findOverlapping

        $plan = $this->explainLast($rec);
        $this->assertUsesKey($plan, 'reservations', 'ix_reservations_overlap');
    }

    #[Group('VT-06')]
    #[Group('BR-15')]
    #[Group('NFR-11')]
    public function testFindExpiredHoldsUsesTheHoldIndex(): void
    {
        $this->seedLargeDataset();
        $rec = $this->recorder();
        $repo = new MySqlReservationRepository($rec);

        $repo->findExpiredHolds($this->clock->now()); // MySqlReservationRepository::findExpiredHolds
        $this->assertUsesKey($this->explainLast($rec), 'reservations', 'ix_reservations_hold');

        // Birim verilince optimizer (unit_id, status) önekli ix_reservations_overlap'i seçebilir (docs/veritabani.md 5.2); ikisi de indekslidir.
        $rec->clearLog();
        $repo->findExpiredHolds($this->clock->now(), 5);
        $this->assertUsesKey($this->explainLast($rec), 'reservations', ['ix_reservations_hold', 'ix_reservations_overlap']);
    }

    #[Group('VT-06')]
    #[Group('BR-11')]
    #[Group('BR-12')]
    #[Group('NFR-11')]
    public function testNightUniquenessLookupUsesTheUniqueNightIndex(): void
    {
        $this->seedLargeDataset();
        $db = $this->c->mysqlDatabase();

        // docs/veritabani.md 5.4 (satır ~191): UNIQUE(unit_id, night_date) denetiminin eşdeğeri aramalar. Depoda bu aramayı yapan
        // ayrı bir metot yoktur; kısıt INSERT sırasında MySQL tarafından uygulanır (MySqlReservationRepository::createWithNights).
        $night = $db->one('SELECT reservation_id, unit_id, night_date FROM reservation_nights ORDER BY reservation_id LIMIT 1');
        self::assertNotNull($night);
        $unitId = (int) $night['unit_id'];
        $point = $db->select('EXPLAIN SELECT * FROM reservation_nights WHERE unit_id = ? AND night_date = ?', [$unitId, $night['night_date']]);
        $this->assertUsesKey($point, 'reservation_nights', 'uq_nights_unit_night');
        self::assertSame('const', $point[0]['type'], 'Tam eşitlik: tek satır (const)');

        $range = $db->select(
            'EXPLAIN SELECT * FROM reservation_nights WHERE unit_id = ? AND night_date >= ? AND night_date < ?',
            [$unitId, '2026-01-01', '2026-12-31']
        );
        $this->assertUsesKey($range, 'reservation_nights', 'uq_nights_unit_night');

        // Depo sorgusu: nightsOf -> PRIMARY (reservation_id, night_date)
        $rec = $this->recorder();
        (new MySqlReservationRepository($rec))->nightsOf((int) $night['reservation_id']); // MySqlReservationRepository::nightsOf
        $this->assertUsesKey($this->explainLast($rec), 'reservation_nights', 'PRIMARY');
    }

    #[Group('VT-06')]
    #[Group('VT-08')]
    #[Group('NFR-05')]
    #[Group('NFR-11')]
    public function testLockUnitSelectUsesPrimaryKeyForASingleRowLock(): void
    {
        $this->seedLargeDataset();
        $rec = $this->recorder();
        $repo = new MySqlReservationRepository($rec);

        $rec->transaction(function () use ($repo): void {
            $repo->lockUnit(9); // MySqlReservationRepository::lockUnit (SELECT ... FOR UPDATE)
        });

        $sql = $rec->log[0]['sql'];
        self::assertStringContainsString('FOR UPDATE', $sql);
        $plan = $this->explainLast($rec);
        $this->assertUsesKey($plan, 'bookable_units', 'PRIMARY');
        self::assertSame('const', $plan[0]['type'], 'Kilit tek satıra uygulanır');
    }

    #[Group('VT-06')]
    #[Group('FR-06')]
    #[Group('NFR-11')]
    public function testFindByStatusUsesTheStatusCityIndex(): void
    {
        $this->seedLargeDataset();
        $rec = $this->recorder();
        $repo = new MySqlPropertyRepository($rec);

        $repo->findByStatus(PropertyStatus::Aktif); // MySqlPropertyRepository::findByStatus
        $this->assertUsesKey($this->explainLast($rec), 'properties', 'ix_properties_status_city');

        $rec->clearLog();
        $repo->findByOwner($this->ownerIds[0]); // MySqlPropertyRepository::findByOwner
        $this->assertUsesKey($this->explainLast($rec), 'properties', 'ix_properties_owner');
    }

    #[Group('VT-06')]
    #[Group('VT-05')]
    #[Group('FR-30')]
    #[Group('NFR-11')]
    public function testReportRowsJoinUsesIndexesOnEveryJoinedTable(): void
    {
        $this->seedLargeDataset();
        $rec = $this->recorder();
        $repo = new MySqlReservationRepository($rec);

        // Sahip süzgeciyle (docs/veritabani.md 5.5, ilk plan): birleştirme ilan -> birim -> rezervasyon -> ödeme
        $repo->reportRows($this->ownerIds[0], $this->range('2026-01-01', '2026-03-01')); // MySqlReservationRepository::reportRows
        self::assertMatchesRegularExpression('/\bJOIN\b/i', $rec->log[0]['sql']);
        $plan = $this->explainLast($rec);
        // 006 sonrası dar tarih aralığında optimize edici ix_reservations_checkin'i (range) da seçebilir; ikisi de indekstir.
        $this->assertUsesKey($plan, 'r', ['ix_reservations_overlap', 'ix_reservations_checkin']);
        $this->assertUsesKey($plan, 'p', 'ix_payments_reservation');
        foreach ($plan as $row) {
            self::assertNotSame('ALL', $row['type'], 'Tablo ' . $row['table'] . ' tam taranmamalı: ' . json_encode($plan));
        }

        // Süzgeçsiz (yönetici): r için dar indeksin taranması (type=index, Using index) beklenir, tabloya gidilmez
        $rec->clearLog();
        $repo->reportRows(null, $this->range('2026-01-01', '2026-03-01'));
        $plan = $this->explainLast($rec);
        $this->assertUsesKey($plan, 'r', ['ix_reservations_overlap', 'ix_reservations_checkin']);
        $this->assertUsesKey($plan, 'p', 'ix_payments_reservation');
    }

    #[Group('VT-06')]
    #[Group('VT-03')]
    public function testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason(): void
    {
        $root = dirname(__DIR__, 3);
        $declared = []; // ad => sütunlar (migration'dan)
        foreach (self::MIGRATIONS as $file) {
            $sql = (string) file_get_contents($root . '/database/migrations/' . $file);
            preg_match_all('/^\s*(?:ADD\s+)?(?:UNIQUE\s+)?KEY\s+(\w+)\s*\(([^)]+)\)/mi', $sql, $m, PREG_SET_ORDER);
            foreach ($m as $hit) {
                $declared[$hit[1]] = array_map(fn (string $c): string => trim($c, " `"), explode(',', $hit[2]));
            }
        }
        self::assertGreaterThanOrEqual(25, count($declared), 'Migration dosyalarından indeksler okunabilmeli');

        // Veritabanındaki gerçek indeksler
        $rows = $this->c->mysqlDatabase()->select(
            'SELECT INDEX_NAME AS ad, COLUMN_NAME AS sutun FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() ORDER BY INDEX_NAME, SEQ_IN_INDEX'
        );
        $actual = [];
        foreach ($rows as $row) {
            $actual[(string) $row['ad']][] = (string) $row['sutun'];
        }

        // Belge: indeks gerekçesi tablosundaki satırlar (ilk hücredeki geri tırnaklı adlar)
        $docs = (string) file_get_contents($root . '/docs/veritabani.md');
        $documented = [];
        foreach (preg_split('/\R/', $docs) ?: [] as $line) {
            if (!str_starts_with($line, '| `')) {
                continue;
            }
            $cells = array_map('trim', explode('|', trim($line, " |\t")));
            if (count($cells) < 5) {
                continue;
            }
            preg_match_all('/`([A-Za-z0-9_]+)`/', $cells[0], $names);
            foreach ($names[1] as $name) {
                $documented[$name][] = ['sorgu' => $cells[3], 'gerekce' => $cells[4]];
            }
        }

        foreach ($declared as $name => $columns) {
            self::assertArrayHasKey($name, $actual, $name . ' indeksi migration\'da var ama veritabanında yok');
            self::assertSame($columns, $actual[$name], $name . ' sütunları migration ile aynı olmalı');
            self::assertArrayHasKey($name, $documented, $name . ' docs/veritabani.md indeks gerekçesi tablosunda yok');
            foreach ($documented[$name] as $entry) {
                self::assertGreaterThanOrEqual(10, mb_strlen($entry['gerekce']), $name . ' için gerekçe yazılmalı');
                self::assertNotSame('', $entry['sorgu'], $name . ' için sorgu (dosya:satır) veya iş kuralı yazılmalı');
            }
        }
        self::assertArrayHasKey('PRIMARY', $documented, 'PRIMARY kullanımı da belgelenmeli');

        // Tersi: veritabanında migration'da tanımlı olmayan indeks (ER dışı) bulunmamalı. Tek istisna: FK için MySQL'in
        // kendiliğinden oluşturduğu indeksler (adı kısıt adıyla aynı, fk_*); bunların kısıtı migration'da tanımlı olmalı.
        $migrationSql = '';
        foreach (self::MIGRATIONS as $file) {
            $migrationSql .= (string) file_get_contents($root . '/database/migrations/' . $file);
        }
        $extra = array_filter(
            array_diff(array_keys($actual), array_keys($declared), ['PRIMARY']),
            fn (string $name): bool => !str_starts_with($name, 'fk_') || !str_contains($migrationSql, 'CONSTRAINT ' . $name . ' FOREIGN KEY')
        );
        self::assertSame([], array_values($extra), 'Migration dışı indeks: ' . implode(', ', $extra));
    }

    // ---------------------------------------------------------------- VT-05: JOIN'li rapor sorgusu

    #[Group('VT-05')]
    #[Group('FR-30')]
    #[Group('BR-30')]
    public function testReportSqlFileComputesHandCalculatedOccupancyAndNetRevenue(): void
    {
        [$hostA, $hostB] = $this->seedReportScenario();
        $statements = $this->reportStatements();
        $db = $this->c->mysqlDatabase();

        // Dosyadaki 2. sorgu (ilan bazında özet): dönem Kasım 2026, [2026-11-01, 2026-12-01)
        $this->bindPeriod($db, '2026-11-01', '2026-12-01', null);
        $summary = $this->byName($db->select($statements['ozet']), 'ilan');

        // Elle hesap (docs: BR-30). A ilanı: R1 5 gece + R2 3 gece (28-30 Kas) + R6 2 gece (1-2 Kas) = 10 dolu gece;
        // girişi Kasım'da olan 4 rezervasyon (R1-R4); net = (3.000 + 2.000) + 5.000 + (2.000 - 2.000) + 0 = 10.000 TL.
        self::assertSame(10, (int) $summary['Ilan A']['dolu_gece']);
        self::assertSame(4, (int) $summary['Ilan A']['rezervasyon']);
        self::assertSame(1000000, $this->kurus($summary['Ilan A']['net_gelir']));
        // B ilanı: R5 10 gece; net = 8.000 - 1.500 iade = 6.500 TL; 1 rezervasyon
        self::assertSame(10, (int) $summary['Ilan B']['dolu_gece']);
        self::assertSame(1, (int) $summary['Ilan B']['rezervasyon']);
        self::assertSame(650000, $this->kurus($summary['Ilan B']['net_gelir']));

        // Doluluk: A = 10 / (2 birim x 30 gece) = %16,67 ; B = 10 / 30 = %33,33
        self::assertSame(1667, (int) round(10 / (2 * 30) * 10000));
        self::assertSame(3333, (int) round(10 / (1 * 30) * 10000));

        // Sahip süzgeci (@ilan_sahibi): yalnızca kendi ilanı
        $this->bindPeriod($db, '2026-11-01', '2026-12-01', $hostB);
        $own = $this->byName($db->select($statements['ozet']), 'ilan');
        self::assertSame(['Ilan B'], array_keys($own));
        self::assertSame($hostA === $hostB, false);

        // Dosyadaki 1. sorgu (rezervasyon başına ödeme/iade): dönemle kesişen 6 rezervasyon (R7 hariç)
        $this->bindPeriod($db, '2026-11-01', '2026-12-01', null);
        $perReservation = $db->select($statements['rezervasyon']);
        self::assertCount(6, $perReservation, 'R7 (Aralık) dönemle kesişmez');
        $byNo = array_column($perReservation, null, 'reservation_no');
        self::assertSame(500000, $this->kurus($byNo['R-1']['odenen']), 'R1: iki başarılı ödeme (3.000 + 2.000); başarısız ödeme sayılmaz');
        self::assertSame(200000, $this->kurus($byNo['R-3']['odenen']));
        self::assertSame(200000, $this->kurus($byNo['R-3']['iade']));
        self::assertSame(0, $this->kurus($byNo['R-4']['odenen']), 'Ödemesi olmayan rezervasyon LEFT JOIN ile listede kalır');
    }

    #[Group('VT-05')]
    #[Group('FR-30')]
    #[Group('BR-30')]
    public function testReportSqlFileMatchesRepositoryReportRowsAndReportService(): void
    {
        [$hostA, $hostB] = $this->seedReportScenario();
        $statements = $this->reportStatements();
        $db = $this->c->mysqlDatabase();
        $from = $this->d('2026-11-01');
        $to = $this->d('2026-11-30');

        // 1) Dosyadaki rezervasyon sorgusu == ReservationRepositoryInterface::reportRows
        $this->bindPeriod($db, '2026-11-01', '2026-12-01', null);
        $sqlRows = [];
        foreach ($db->select($statements['rezervasyon']) as $row) {
            $sqlRows[(int) $row['id']] = [(string) $row['status'], $this->kurus($row['odenen']), $this->kurus($row['iade'])];
        }
        $repoRows = [];
        foreach ($this->c->reservations()->reportRows(null, $this->range('2026-11-01', '2026-12-01')) as $r) {
            $repoRows[$r->reservationId] = [$r->status->value, $r->paid, $r->refunded];
        }
        ksort($sqlRows);
        ksort($repoRows);
        self::assertSame($sqlRows, $repoRows, 'SQL dosyası ile depo sorgusu aynı rezervasyon/ödeme/iade değerlerini verir');

        // 2) Dosyadaki ilan özeti == ReportService (yönetici görünümü)
        $this->bindPeriod($db, '2026-11-01', '2026-12-01', null);
        $summary = $this->byName($db->select($statements['ozet']), 'ilan');
        $report = $this->c->reportService()->build(null, $from, $to);
        self::assertCount(2, $report->byProperty);
        foreach ($report->byProperty as $row) {
            self::assertArrayHasKey($row->label, $summary);
            self::assertSame((int) $summary[$row->label]['dolu_gece'], $row->occupiedNights, $row->label . ' dolu gece');
            self::assertSame((int) $summary[$row->label]['rezervasyon'], $row->reservationCount, $row->label . ' rezervasyon sayısı');
            self::assertSame($this->kurus($summary[$row->label]['net_gelir']), $row->netRevenue, $row->label . ' net gelir');
        }
        self::assertSame(20, $report->total->occupiedNights);
        self::assertSame(5, $report->total->reservationCount);
        self::assertSame(1650000, $report->total->netRevenue);
        self::assertSame(2222, $report->total->occupancyBp, '20 / (3 x 30) = %22,22');

        // 3) Sahip görünümü (@ilan_sahibi = A sahibi)
        $this->bindPeriod($db, '2026-11-01', '2026-12-01', $hostA);
        $own = $this->byName($db->select($statements['ozet']), 'ilan');
        $ownReport = $this->c->reportService()->build($hostA, $from, $to);
        self::assertSame(['Ilan A'], array_keys($own));
        self::assertSame(10, $ownReport->total->occupiedNights);
        self::assertSame(1667, $ownReport->total->occupancyBp);
        self::assertSame($this->kurus($own['Ilan A']['net_gelir']), $ownReport->total->netRevenue);
        self::assertSame(1000000, $ownReport->total->netRevenue);
        self::assertSame($hostB === $hostA, false);
    }

    #[Group('VT-05')]
    #[Group('FR-30')]
    public function testReportQueriesReallyUseJoins(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/database/sorgular/doluluk-gelir-raporu.sql');
        $code = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        self::assertGreaterThanOrEqual(5, preg_match_all('/\bJOIN\b/i', $code), 'Dosyadaki sorgularda en az 5 JOIN (INNER + LEFT) bulunmalı');
        self::assertMatchesRegularExpression('/\bLEFT\s+JOIN\s+payments\b/i', $code);
        self::assertMatchesRegularExpression('/\bJOIN\s+bookable_units\b/i', $code);
        self::assertMatchesRegularExpression('/\bJOIN\s+properties\b/i', $code);

        // Uygulamanın çalıştırdığı sorgu da JOIN'lidir (MySqlReservationRepository::reportRows)
        $rec = $this->recorder();
        (new MySqlReservationRepository($rec))->reportRows(null, $this->range('2026-11-01', '2026-12-01'));
        self::assertGreaterThanOrEqual(3, preg_match_all('/\bJOIN\b/i', $rec->log[0]['sql']));
        self::assertStringContainsString('LEFT JOIN payments', $rec->log[0]['sql']);
    }

    // ---------------------------------------------------------------- yardımcılar

    /** @var list<int> */
    private array $ownerIds = [];

    /** Kaydedici bağlantı: depo çağrılarının gerçek SQL ve parametrelerini tutar (ayrı bağlantı; veri taahhüt edilmiş olmalı). */
    private function recorder(): RecordingMySqlDatabase
    {
        $s = $this->c->settings;

        return new RecordingMySqlDatabase($s->dbHost, $s->dbPort, $s->dbName, $s->dbUser, $s->dbPassword);
    }

    /**
     * Kaydedicinin son SQL'ini aynı parametrelerle EXPLAIN eder (depo ile aynı metin).
     *
     * @return list<array<string, mixed>>
     */
    private function explainLast(RecordingMySqlDatabase $rec): array
    {
        self::assertNotSame([], $rec->log, 'Depo hiç sorgu çalıştırmadı');
        $last = $rec->log[count($rec->log) - 1];

        return $this->c->mysqlDatabase()->select('EXPLAIN ' . $last['sql'], $last['params']);
    }

    /**
     * @param list<array<string, mixed>> $plan
     * @param string|list<string> $expectedKey
     */
    private function assertUsesKey(array $plan, string $table, string|array $expectedKey): void
    {
        $rows = array_values(array_filter($plan, fn (array $r): bool => ($r['table'] ?? null) === $table));
        $dump = json_encode($plan, JSON_UNESCAPED_UNICODE);
        self::assertCount(1, $rows, $table . ' için plan satırı bulunamadı: ' . $dump);
        $row = $rows[0];
        $expected = (array) $expectedKey;
        self::assertNotNull($row['key'], 'Hiç indeks seçilmedi (possible_keys=' . json_encode($row['possible_keys']) . '): ' . $dump);
        self::assertContains($row['key'], $expected, 'Beklenen indeks ' . implode('|', $expected) . ': ' . $dump);
        self::assertNotSame('ALL', $row['type'], 'Tam tablo taraması olmamalı: ' . $dump);
        self::assertStringContainsString((string) $row['key'], (string) $row['possible_keys']);
    }

    /**
     * Optimizer'ın gerçekçi seçim yapması için 300 rezervasyon / 60 birim / 150 ilan üretir ve istatistikleri günceller.
     * Rezervasyonların çoğu Tamamlandı (seçici olmayan durum), %10'u Beklemede: indeksli arama satırların küçük kısmını okur.
     */
    private function seedLargeDataset(): void
    {
        $now = $this->clock->now();
        $db = $this->c->mysqlDatabase();
        $owners = [(int) $this->user(Role::IlanSahibi)->id, (int) $this->user(Role::IlanSahibi)->id, (int) $this->user(Role::IlanSahibi)->id];
        $this->ownerIds = $owners;

        $this->c->tx()->transactional(function () use ($now, $owners): void {
            // 150 ilan: 10 Aktif, 40 Pasif, 100 Taslak (status koşulu seçici); sahipler üçe bölünür
            $propertyIds = [];
            for ($i = 0; $i < 150; $i++) {
                $status = $i < 10 ? PropertyStatus::Aktif : ($i < 50 ? PropertyStatus::Pasif : PropertyStatus::Taslak);
                $saved = $this->c->properties()->save(new Property(
                    null,
                    $owners[$i % 3],
                    'Ilan ' . $i,
                    PropertyType::Otel,
                    'Test ilanı açıklaması yeterince uzun.',
                    'Merkez',
                    'Sehir' . ($i % 20),
                    BookingMode::Aninda,
                    CancellationPolicy::Orta,
                    $status,
                ));
                $propertyIds[] = (int) $saved->id;
            }
            // 60 birim (ilk 20 ilana 3'er)
            $unitIds = [];
            for ($u = 0; $u < 60; $u++) {
                $unitIds[] = (int) $this->unit($propertyIds[intdiv($u, 3)], 1000, 2, 'B' . $u)->id;
            }

            $base = new DateTimeImmutable('2026-01-01');
            for ($i = 0; $i < 300; $i++) {
                $status = match (true) {
                    $i % 10 === 0 => ReservationStatus::Beklemede,
                    $i % 7 === 0 => ReservationStatus::IptalEdildi,
                    default => ReservationStatus::Tamamlandi,
                };
                $checkIn = $base->modify('+' . (($i * 3) % 300) . ' days');
                $unitId = $unitIds[$i % 60];
                $expires = $status === ReservationStatus::Beklemede ? ($i % 20 === 0 ? $now->modify('-30 minutes') : $now->modify('+30 minutes')) : null;
                $res = $this->c->reservations()->createWithNights(
                    new Reservation(
                        null,
                        'RZ-' . $i,
                        $this->customerId,
                        $unitId,
                        $checkIn,
                        $checkIn->modify('+3 days'),
                        1,
                        $status,
                        $expires,
                        300000,
                        CancellationPolicy::Orta,
                        'key-' . $i,
                        'Test',
                        '0532 000 00 00',
                        null,
                        null,
                        null,
                        0,
                        $now,
                        $now,
                    ),
                    [],
                    $i < 60 ? [$checkIn, $checkIn->modify('+1 day'), $checkIn->modify('+2 days')] : [], // i < 60: her birimde tek rezervasyon, gece çakışması yok
                );
                if ($i % 3 === 0) {
                    $this->c->payments()->save(new Payment(null, (int) $res->id, 'SIM-' . $i, 300000, 0, 'TRY', PaymentStatus::Basarili, $now));
                }
            }
        });
        $db->select('ANALYZE TABLE properties, bookable_units, reservations, reservation_nights, payments');
    }

    /**
     * Rapor senaryosu (Kasım 2026, dönem [2026-11-01, 2026-12-01)); iki ilan, üç birim.
     *   R1  A1  05-10 Kas  Onaylandı   5 gece  ödemeler: 3.000 + 2.000 başarılı, 700 başarısız (sayılmaz)
     *   R2  A2  28 Kas-03 Ara  Tamamlandı  dönemle 3 gece  ödeme 5.000 başarılı
     *   R3  A1  20-22 Kas  İptal   ödeme 2.000 iade_edildi (iade 2.000)
     *   R4  A1  24-26 Kas  Beklemede  ödeme yok
     *   R5  B1  10-20 Kas  Onaylandı  10 gece  ödeme 8.000 kismen_iade (iade 1.500)
     *   R6  A1  28 Eki-03 Kas  Onaylandı  dönemle 2 gece (giriş dönem dışı: gelire/sayıya girmez)  ödeme 3.000
     *   R7  A2  05-08 Ara  Onaylandı  dönem dışı
     *
     * @return array{0: int, 1: int} [A ilanının sahibi, B ilanının sahibi]
     */
    private function seedReportScenario(): array
    {
        $now = $this->clock->now();
        $hostA = (int) $this->user(Role::IlanSahibi)->id;
        $hostB = (int) $this->user(Role::IlanSahibi)->id;
        $desc = 'Test ilanı açıklaması yeterince uzun.';
        $propA = $this->c->properties()->save(new Property(
            null,
            $hostA,
            'Ilan A',
            PropertyType::Otel,
            $desc,
            'Merkez',
            'Trabzon',
            BookingMode::Aninda,
            CancellationPolicy::Orta,
            PropertyStatus::Aktif
        ));
        $propB = $this->c->properties()->save(new Property(
            null,
            $hostB,
            'Ilan B',
            PropertyType::Otel,
            $desc,
            'Merkez',
            'Rize',
            BookingMode::Aninda,
            CancellationPolicy::Orta,
            PropertyStatus::Aktif
        ));
        $a1 = (int) $this->unit((int) $propA->id, 1000, 2, 'A1')->id;
        $a2 = (int) $this->unit((int) $propA->id, 1000, 2, 'A2')->id;
        $b1 = (int) $this->unit((int) $propB->id, 1000, 2, 'B1')->id;

        $make = function (int $n, int $unit, string $in, string $out, ReservationStatus $status) use ($now): Reservation {
            return $this->c->reservations()->createWithNights(
                new Reservation(
                    null,
                    'R-' . $n,
                    $this->customerId,
                    $unit,
                    $this->d($in),
                    $this->d($out),
                    1,
                    $status,
                    $status === ReservationStatus::Beklemede ? $now->modify('+10 minutes') : null,
                    100000,
                    CancellationPolicy::Orta,
                    'rk-' . $n,
                    'Test',
                    '0532 000 00 00',
                    null,
                    null,
                    null,
                    0,
                    $now,
                    $now,
                ),
                [],
                [],
            );
        };
        $pay = function (Reservation $r, string $ref, int $tl, int $refundTl, PaymentStatus $status) use ($now): void {
            $this->c->payments()->save(new Payment(null, (int) $r->id, $ref, $tl * 100, $refundTl * 100, 'TRY', $status, $now));
        };

        $r1 = $make(1, $a1, '2026-11-05', '2026-11-10', ReservationStatus::Onaylandi);
        $pay($r1, 'P-1a', 3000, 0, PaymentStatus::Basarili);
        $pay($r1, 'P-1b', 2000, 0, PaymentStatus::Basarili);
        $pay($r1, 'P-1c', 700, 0, PaymentStatus::Basarisiz);
        $r2 = $make(2, $a2, '2026-11-28', '2026-12-03', ReservationStatus::Tamamlandi);
        $pay($r2, 'P-2', 5000, 0, PaymentStatus::Basarili);
        $r3 = $make(3, $a1, '2026-11-20', '2026-11-22', ReservationStatus::IptalEdildi);
        $pay($r3, 'P-3', 2000, 2000, PaymentStatus::IadeEdildi);
        $make(4, $a1, '2026-11-24', '2026-11-26', ReservationStatus::Beklemede);
        $r5 = $make(5, $b1, '2026-11-10', '2026-11-20', ReservationStatus::Onaylandi);
        $pay($r5, 'P-5', 8000, 1500, PaymentStatus::KismenIade);
        $r6 = $make(6, $a1, '2026-10-28', '2026-11-03', ReservationStatus::Onaylandi);
        $pay($r6, 'P-6', 3000, 0, PaymentStatus::Basarili);
        $make(7, $a2, '2026-12-05', '2026-12-08', ReservationStatus::Onaylandi);

        return [$hostA, $hostB];
    }

    /**
     * Rapor SQL dosyasını okur; yorum satırlarını atar, ifadeleri ayırır. Dosyadaki SET satırı kullanılmaz (dönem testte bağlanır).
     *
     * @return array{rezervasyon: string, ozet: string}
     */
    private function reportStatements(): array
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/database/sorgular/doluluk-gelir-raporu.sql');
        $code = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $parts = array_values(array_filter(array_map('trim', explode(';', $code)), fn (string $p): bool => $p !== ''));
        self::assertCount(3, $parts, 'Dosyada SET + 2 SELECT bekleniyor');
        self::assertStringStartsWith('SET @baslangic', $parts[0]);
        self::assertStringContainsString('@bitis_haric', $parts[1]);

        return ['rezervasyon' => $parts[1], 'ozet' => $parts[2]];
    }

    /** Dosyanın kullandığı oturum değişkenlerini belirli döneme bağlar (aynı bağlantıda kalıcıdır). */
    private function bindPeriod(MySqlDatabase $db, string $start, string $endExclusive, ?int $owner): void
    {
        $stmt = $db->pdo()->prepare('SET @baslangic = ?, @bitis_haric = ?, @ilan_sahibi = ?');
        $stmt->bindValue(1, $start);
        $stmt->bindValue(2, $endExclusive);
        $stmt->bindValue(3, $owner, $owner === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function byName(array $rows, string $column): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row[$column]] = $row;
        }

        return $out;
    }

    /** DECIMAL(TL) -> kuruş (tam sayı). */
    private function kurus(mixed $decimal): int
    {
        return (int) round((float) $decimal * 100);
    }
}
