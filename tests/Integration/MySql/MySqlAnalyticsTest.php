<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Model\Analytics\CityPerformance;
use App\Repository\Json\JsonAnalyticsRepository;
use App\Repository\Json\JsonDatabase;
use App\Repository\Json\JsonDataSnapshot;
use App\Repository\MySql\MySqlAnalyticsRepository;
use App\Seed\DemoSeeder;
use App\Support\Row;
use App\Support\Settings;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;
use Tests\Support\RecordingMySqlDatabase;
use Tests\Support\TestSettings;

/**
 * Yönetici analizleri (FR-30, BR-30) için MySQL denetimleri; JSON kipinde atlanır:
 *   EVOTEL_TEST_STORAGE=mysql EVOTEL_TEST_DB_NAME=<ad>_test vendor/bin/phpunit tests/Integration/MySql/MySqlAnalyticsTest.php
 *
 *  1) Aynı (sabit tohumlu sentetik) veri üzerinde JSON ve MySQL depoları AYNI sonucu verir.
 *  2) database/sorgular/analiz-*.sql dosyaları, uygulamanın çalıştırdığı sorgularla aynı satırları üretir.
 *  3) Sorgular gerçekten JOIN + GROUP BY + pencere fonksiyonu kullanır; şehir sorgusu indeks kullanır (EXPLAIN).
 */
#[Group('mysql')]
#[Group('VT-05')]
#[Group('FR-30')]
#[Group('BR-30')]
#[Group('FR-47')]
final class MySqlAnalyticsTest extends AppTestCase
{
    private const FILES = ['analiz-sehir-performansi', 'analiz-aylik-trend', 'analiz-iptal-ret-orani', 'analiz-musteri-segmenti'];

    protected function settings(): Settings
    {
        return TestSettings::create($this->dir, demoExtra: [12, 80, 4]); // küçük ama çok şehirli, çok müşterili hacim
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!$this->usesMySql()) {
            self::markTestSkipped('MySQL testleri için: composer test:mysql (EVOTEL_TEST_STORAGE=mysql).');
        }
        (new DemoSeeder($this->c))->run();
        $this->c->mysqlDatabase()->select('ANALYZE TABLE reservations, payments, bookable_units, properties'); // ANALYZE sonuç kümesi döndürür
    }

    /** @return array{MySqlAnalyticsRepository, JsonAnalyticsRepository} */
    private function repositories(): array
    {
        $jsonDb = new JsonDatabase($this->dir . '/json-kopya');
        (new JsonDataSnapshot($jsonDb))->importTables($this->c->dataSnapshot()->exportTables());

        return [new MySqlAnalyticsRepository($this->c->mysqlDatabase()), new JsonAnalyticsRepository($jsonDb)];
    }

    /**
     * @param list<CityPerformance> $rows
     * @return list<CityPerformance>
     */
    private function byRankThenName(array $rows): array
    {
        // Eşit sıradaki şehirlerin sırası MySQL harmanlamasına bağlıdır; servis aynı kuralla sıralar (AnalyticsService)
        usort($rows, fn (CityPerformance $a, CityPerformance $b): int => [$a->rank, mb_strtolower($a->city)] <=> [$b->rank, mb_strtolower($b->city)]);

        return $rows;
    }

    public function testJsonAndMySqlRepositoriesReturnTheSameResultsOnSeededData(): void
    {
        [$mysql, $json] = $this->repositories();

        foreach ([['2024-01-01', '2027-01-01'], ['2026-10-01', '2026-11-01'], ['2025-06-01', '2025-09-01']] as [$from, $to]) {
            $period = $this->range($from, $to);
            $label = $from . ' / ' . $to;

            $cities = $mysql->cityPerformance($period);
            self::assertGreaterThan(3, count($cities), 'çok şehirli veri');
            self::assertEquals($this->byRankThenName($cities), $this->byRankThenName($json->cityPerformance($period)), 'şehir ' . $label);

            self::assertEquals($mysql->propertyCancellations($period, 3), $json->propertyCancellations($period, 3), 'iptal ' . $label);
            self::assertEquals($mysql->propertyCancellations($period, 1), $json->propertyCancellations($period, 1), 'iptal (en az 1) ' . $label);
            self::assertEquals($mysql->customerSegments($period, 10), $json->customerSegments($period, 10), 'müşteri ' . $label);
            self::assertEquals($mysql->customerSegments($period, 1000), $json->customerSegments($period, 1000), 'müşteri (tümü, çeyrekler) ' . $label);
        }
        $first = $this->d('2025-11-01');
        $trend = $mysql->monthlyTrend($first, 12);
        self::assertCount(12, $trend);
        self::assertNull($trend[0]->previousNetRevenue);
        self::assertEquals($trend, $json->monthlyTrend($first, 12), 'aylık trend');
        self::assertGreaterThan(0, array_sum(array_map(fn ($p) => $p->reservationCount, $trend)), 'trend penceresinde gerçek veri var');

        $segments = $mysql->customerSegments($this->range('2024-01-01', '2027-01-01'), 1000);
        self::assertSame([1, 2, 3, 4], array_values(array_unique(array_map(fn ($s) => $s->quartile, $segments))), 'NTILE(4): dört çeyrek');
    }

    public function testSqlFilesProduceTheSameRowsAsTheRepositoryQueries(): void
    {
        $db = $this->c->mysqlDatabase();
        $repo = new MySqlAnalyticsRepository($db);
        $period = $this->range('2026-09-01', '2026-12-01');
        $kurus = fn (mixed $v): ?int => $v === null ? null : Row::decimal(['v' => (string) $v], 'v');
        $vars = ['@baslangic' => '2026-09-01', '@bitis_haric' => '2026-12-01', '@en_az' => 3, '@ilk_ay' => '2025-12-01', '@ay_sayisi' => 12];

        $run = function (string $file) use ($db, $vars): array {
            $statements = $this->statements($file);
            foreach ($statements['set'] as $set) {
                $db->exec($set); // dosyadaki varsayılan değişkenler
            }
            foreach ($vars as $name => $value) {
                if (str_contains($statements['query'] . implode(' ', $statements['set']), $name)) {
                    $stmt = $db->pdo()->prepare('SET ' . $name . ' = ?');
                    $stmt->bindValue(1, $value);
                    $stmt->execute();
                }
            }

            return $db->select($statements['query']);
        };

        $city = array_map(
            fn (array $r): array => [$r['sehir'], (int) $r['ilan_sayisi'], (int) $r['satilan_gece'], $kurus($r['net_gelir']), (int) $r['gelir_sirasi']],
            $run('analiz-sehir-performansi')
        );
        self::assertSame(
            $city,
            array_map(fn ($c) => [$c->city, $c->propertyCount, $c->nightsSold, $c->netRevenue, $c->rank], $repo->cityPerformance($period))
        );
        self::assertNotSame([], $city);

        $trend = array_map(
            fn (array $r): array => [(string) $r['ay'], (int) $r['rezervasyon'], $kurus($r['net_gelir']), $kurus($r['onceki_net_gelir'])],
            $run('analiz-aylik-trend')
        );
        $points = $repo->monthlyTrend(new DateTimeImmutable('2025-12-01'), 12);
        self::assertSame(
            $trend,
            array_map(fn ($p) => [$p->month->format('Y-m-d'), $p->reservationCount, $p->netRevenue, $p->previousNetRevenue], $points)
        );
        self::assertCount(12, $trend);

        $cancel = array_map(
            fn (array $r): array => [(int) $r['ilan_id'], (string) $r['ilan'], (int) $r['toplam'], (int) $r['iptal'], (int) $r['ret'], (int) $r['suresi_dolan']],
            $run('analiz-iptal-ret-orani')
        );
        self::assertSame(
            $cancel,
            array_map(
                fn ($c) => [$c->propertyId, $c->propertyName, $c->total, $c->cancelled, $c->rejected, $c->expired],
                $repo->propertyCancellations($period, 3)
            )
        );
        self::assertNotSame([], $cancel);

        $customers = array_map(
            fn (array $r): array => [
                (int) $r['musteri_id'], (string) $r['ad_soyad'], (int) $r['rezervasyon'], (int) $r['tamamlanan'],
                $kurus($r['harcama']), (string) $r['ilk_giris'], (string) $r['son_giris'], (int) $r['ceyrek'],
            ],
            $run('analiz-musteri-segmenti')
        );
        self::assertSame(
            $customers,
            array_map(
                fn ($c) => [
                    $c->customerId, $c->name, $c->reservationCount, $c->completedStays, $c->totalSpent,
                    $c->firstCheckIn->format('Y-m-d'), $c->lastCheckIn->format('Y-m-d'), $c->quartile,
                ],
                $repo->customerSegments($period, 10)
            )
        );
        self::assertCount(10, $customers);
    }

    public function testQueriesUseJoinsGroupByAndWindowFunctions(): void
    {
        $expected = ['analiz-sehir-performansi' => 'RANK()', 'analiz-aylik-trend' => 'LAG(', 'analiz-iptal-ret-orani' => null, 'analiz-musteri-segmenti' => 'NTILE(4)'];
        foreach ($expected as $file => $window) {
            $code = $this->statements($file)['query'];
            self::assertMatchesRegularExpression('/\bJOIN\b/i', $code, $file);
            self::assertMatchesRegularExpression('/\bGROUP BY\b/i', $code, $file);
            if ($window !== null) {
                self::assertStringContainsString($window, $code, $file);
            }
        }

        // Uygulamanın gerçekte çalıştırdığı SQL de aynı pencere fonksiyonlarını kullanır
        $rec = $this->recorder();
        $repo = new MySqlAnalyticsRepository($rec);
        $period = $this->range('2026-10-01', '2026-11-01');
        $repo->cityPerformance($period);
        $repo->monthlyTrend($this->d('2026-01-01'), 3);
        $repo->customerSegments($period, 3);
        self::assertCount(3, $rec->log);
        self::assertStringContainsString('RANK() OVER (ORDER BY net_gelir DESC)', $rec->log[0]['sql']);
        self::assertStringContainsString('LAG(net_gelir) OVER (ORDER BY ay)', $rec->log[1]['sql']);
        self::assertStringContainsString('NTILE(4) OVER', $rec->log[2]['sql']);
        foreach ($rec->log as $entry) {
            self::assertStringNotContainsString('2026-', $entry['sql'], 'değerler SQL metnine gömülmez, ? ile bağlanır');
        }

        $this->assertCityQueryUsesIndexes();
    }

    private function recorder(): RecordingMySqlDatabase
    {
        $s = $this->c->settings;

        return new RecordingMySqlDatabase($s->dbHost, $s->dbPort, $s->dbName, $s->dbUser, $s->dbPassword);
    }

    /** Şehir sorgusu EXPLAIN: indeks kullanır, tam tablo taraması yok (testQueriesUse... içinden çağrılır; veri yüklemesi bir kez). */
    private function assertCityQueryUsesIndexes(): void
    {
        $rec = $this->recorder();
        (new MySqlAnalyticsRepository($rec))->cityPerformance($this->range('2026-01-01', '2026-12-01'));
        $last = $rec->log[count($rec->log) - 1];

        $plan = $this->c->mysqlDatabase()->select('EXPLAIN ' . $last['sql'], $last['params']);
        $byTable = [];
        foreach ($plan as $row) {
            $byTable[(string) $row['table']] = $row;
        }
        self::assertNotSame('ALL', $byTable['u']['type'] ?? null, json_encode($plan, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertNotSame('ALL', $byTable['r']['type'] ?? null, json_encode($plan, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertNotNull($byTable['r']['key'] ?? null, 'rezervasyonlara indeksle erişilir');
        self::assertNotNull($byTable['u']['key'] ?? null, 'birimlere indeksle erişilir');
    }

    /**
     * SQL dosyasını çözer: yorum satırlarını atar, "SET ..." ifadelerini ve tek sorguyu ayırır.
     *
     * @return array{set: list<string>, query: string}
     */
    private function statements(string $file): array
    {
        self::assertContains($file, self::FILES);
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/database/sorgular/' . $file . '.sql');
        $code = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $parts = array_values(array_filter(array_map('trim', explode(';', $code)), fn (string $s): bool => $s !== ''));
        $set = [];
        $query = '';
        foreach ($parts as $part) {
            if (str_starts_with($part, 'SET ')) {
                $set[] = $part;
            } else {
                $query = $part;
            }
        }
        self::assertNotSame('', $query, $file);

        return ['set' => $set, 'query' => $query];
    }
}
