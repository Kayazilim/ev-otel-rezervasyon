<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Model\ReservationStatus;
use App\Model\Role;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;

/**
 * Yönetici analizleri (FR-30, BR-30): elle hesaplanmış küçük veriyle, seçili depoda (JSON varsayılan; MySQL için
 * EVOTEL_TEST_STORAGE=mysql). Beklenen değerler iki depoda da aynı sabitlerdir; bu da JSON ve MySQL'in aynı
 * sonucu verdiğinin kanıtıdır (büyük veride doğrudan karşılaştırma: MySqlAnalyticsTest).
 *
 * Senaryo (bugün 1 Kasım 2026, birim gecesi 1.000 TL, Orta politika):
 *   Trabzon: ilan A (A1, A2). Rize: ilan B (B1) ve D (D1). Ordu: ilan C, Artvin: ilan E (rezervasyonsuz).
 *   R1 g1 A1 5-10 Kas 5.000 · R2 g1 A2 28 Kas-3 Ara 5.000 · R3 g2 B1 10-12 Kas 2.000 (tamamlandı) ·
 *   R4 g2 D1 5-8 Ara 3.000 · R5 g1 A1 20-22 Kas 2.000, iptal, %100 iade · R6 g3 B1 15-16 Kas ödemesiz Beklemede ·
 *   R7 g3 A1 10-12 Oca 2.000 · R8 g3 A2 12-13 Kas ödemesiz, iptal · R9 g4 B1 20-21 Kas 1.000 (tamamlandı) ·
 *   R10 g5 D1 25-26 Kas ödemesiz Beklemede.
 */
#[Group('FR-30')]
#[Group('BR-30')]
#[Group('VT-05')]
#[Group('FR-47')]
final class AnalyticsRepositoryTest extends AppTestCase
{
    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $host = $this->user(Role::IlanSahibi);
        $g = [];
        foreach (['g1', 'g2', 'g3', 'g4', 'g5'] as $name) {
            $g[$name] = (int) $this->user()->id;
            $this->ids[$name] = $g[$name];
        }
        $propA = $this->property((int) $host->id, city: 'Trabzon');
        $propB = $this->property((int) $host->id, city: 'Rize');
        $propD = $this->property((int) $host->id, city: 'Rize');
        $this->property((int) $host->id, city: 'Ordu');
        $this->property((int) $host->id, city: 'Artvin');
        $this->ids['propA'] = (int) $propA->id;
        $this->ids['propB'] = (int) $propB->id;
        $a1 = $this->unit((int) $propA->id, 1000, 2, 'A1');
        $a2 = $this->unit((int) $propA->id, 1000, 2, 'A2');
        $b1 = $this->unit((int) $propB->id, 1000, 2, 'B1');
        $d1 = $this->unit((int) $propD->id, 1000, 2, 'D1');

        $this->bookAndPay($g['g1'], $a1, '2026-11-05', '2026-11-10');
        $this->bookAndPay($g['g1'], $a2, '2026-11-28', '2026-12-03');
        $r3 = $this->bookAndPay($g['g2'], $b1, '2026-11-10', '2026-11-12');
        $this->bookAndPay($g['g2'], $d1, '2026-12-05', '2026-12-08');
        $r5 = $this->bookAndPay($g['g1'], $a1, '2026-11-20', '2026-11-22');
        $this->c->reservationService()->cancelByCustomer($r5->number, $g['g1']);
        $this->book($g['g3'], $b1, '2026-11-15', '2026-11-16');
        $this->bookAndPay($g['g3'], $a1, '2027-01-10', '2027-01-12');
        $r8 = $this->book($g['g3'], $a2, '2026-11-12', '2026-11-13');
        $this->c->reservationService()->cancelByCustomer($r8->number, $g['g3']);
        $r9 = $this->bookAndPay($g['g4'], $b1, '2026-11-20', '2026-11-21');
        $this->book($g['g5'], $d1, '2026-11-25', '2026-11-26');

        foreach ([$r3, $r9] as $done) { // konaklama tamamlandı (zamanlanmış görevin yaptığı koşullu güncelleme)
            self::assertTrue($this->c->reservations()->updateStatusIf((int) $done->id, ReservationStatus::Onaylandi, ReservationStatus::Tamamlandi));
        }
    }

    public function testCityPerformanceHasRevenueRankingWithTies(): void
    {
        $rows = $this->c->analytics()->cityPerformance($this->range('2026-11-01', '2026-12-01'));

        self::assertSame(
            [
                ['Trabzon', 1, 8, 1000000, 1],  // R1 5 gece + R2'nin 3 gecesi; net 5.000 + 5.000 (R5 iade edildi: 0)
                ['Rize', 2, 3, 300000, 2],      // R3 2 gece + R9 1 gece; net 2.000 + 1.000
                ['Artvin', 1, 0, 0, 3],         // eşit gelir aynı sırayı alır
                ['Ordu', 1, 0, 0, 3],
            ],
            array_map(fn ($c) => [$c->city, $c->propertyCount, $c->nightsSold, $c->netRevenue, $c->rank], $rows)
        );
    }

    public function testMonthlyTrendHasZeroMonthsAndLagStartsWithNull(): void
    {
        $points = $this->c->analytics()->monthlyTrend($this->d('2026-09-01'), 5);

        self::assertSame(
            [
                ['2026-09-01', 0, 0, null],
                ['2026-10-01', 0, 0, 0],
                ['2026-11-01', 8, 1300000, 0],      // 6 + R9 + R10 = 8 rezervasyon; 5.000 + 5.000 + 2.000 + 1.000
                ['2026-12-01', 1, 300000, 1300000],
                ['2027-01-01', 1, 200000, 300000],
            ],
            array_map(fn ($p) => [$p->month->format('Y-m-d'), $p->reservationCount, $p->netRevenue, $p->previousNetRevenue], $points)
        );
    }

    public function testCancellationCountsRespectMinimumReservations(): void
    {
        $period = $this->range('2026-11-01', '2026-12-01');
        $repo = $this->c->analytics();

        $min3 = $repo->propertyCancellations($period, 3);
        self::assertSame(
            [[$this->ids['propA'], 4, 2, 0, 0], [$this->ids['propB'], 3, 0, 0, 0]],
            array_map(fn ($c) => [$c->propertyId, $c->total, $c->cancelled, $c->rejected, $c->expired], $min3),
            'A: R1, R2, R5 (iptal), R8 (iptal); B: R3, R6, R9; D yalnızca 1 rezervasyon (elenir)'
        );
        self::assertCount(1, $repo->propertyCancellations($period, 4));
        self::assertSame([], $repo->propertyCancellations($period, 5));
        self::assertCount(3, $repo->propertyCancellations($period, 1), 'A, B ve D');
    }

    public function testCustomerSegmentsAreRankedBySpendWithQuartiles(): void
    {
        $rows = $this->c->analytics()->customerSegments($this->range('2026-11-01', '2026-12-01'), 10);

        self::assertSame(
            [
                [$this->ids['g1'], 3, 0, 1000000, '2026-11-05', '2026-11-28', 1],
                [$this->ids['g2'], 1, 1, 200000, '2026-11-10', '2026-11-10', 1],  // 5 müşteri: ilk grup 2 kişi
                [$this->ids['g4'], 1, 1, 100000, '2026-11-20', '2026-11-20', 2],
                [$this->ids['g3'], 2, 0, 0, '2026-11-12', '2026-11-15', 3],       // harcama eşit: kimlik sırası
                [$this->ids['g5'], 1, 0, 0, '2026-11-25', '2026-11-25', 4],
            ],
            array_map(
                fn ($c) => [
                    $c->customerId, $c->reservationCount, $c->completedStays, $c->totalSpent,
                    $c->firstCheckIn->format('Y-m-d'), $c->lastCheckIn->format('Y-m-d'), $c->quartile,
                ],
                $rows
            )
        );
        self::assertSame('Test Musteri', $rows[0]->name);

        $top2 = $this->c->analytics()->customerSegments($this->range('2026-11-01', '2026-12-01'), 2);
        self::assertCount(2, $top2);
        self::assertSame(1, $top2[1]->quartile, 'çeyrek, LIMIT öncesi tüm müşteriler üzerinden hesaplanır');
        self::assertSame([], $this->c->analytics()->customerSegments($this->range('2030-01-01', '2030-02-01'), 10));
    }

    public function testServiceBuildsFullReportFromRealRepository(): void
    {
        $report = $this->c->analyticsService()->build($this->d('2026-11-01'), $this->d('2026-11-30'));

        self::assertSame('Trabzon', $report->cities[0]->city);
        self::assertCount(12, $report->trend);
        self::assertSame('2025-12-01', $report->trend[0]->month->format('Y-m-d'));
        self::assertNull($report->trend[0]->changeBp, 'ilk ay');
        $november = $report->trend[11];
        self::assertSame('2026-11-01', $november->month->format('Y-m-d'));
        self::assertNull($november->changeBp, 'önceki ay geliri 0: tanımsız');
        self::assertSame(1300000, $november->netRevenue);
        self::assertSame(5000, $report->cancellations[0]->cancelBp, 'A ilanı: 2/4');
        self::assertSame(1000000, $report->customers[0]->totalSpent);
    }

    public function testCitiesDifferingOnlyByCaseOrAccentAreSeparateRows(): void
    {
        $host = $this->user(Role::IlanSahibi);
        $this->property((int) $host->id, city: 'izmir');
        $this->property((int) $host->id, city: 'İzmir');

        $cities = array_map(fn ($c) => $c->city, $this->c->analytics()->cityPerformance($this->range('2026-11-01', '2026-12-01')));

        self::assertContains('izmir', $cities);
        self::assertContains('İzmir', $cities);
        self::assertCount(6, $cities, 'Trabzon, Rize, Ordu, Artvin + iki İzmir yazımı (JSON ve MySQL aynı)');
    }

    public function testMonthlyTrendWithoutMonthsIsEmptyAndFirstMonthIsNormalized(): void
    {
        self::assertSame([], $this->c->analytics()->monthlyTrend($this->d('2026-11-01'), 0));
        self::assertSame([], $this->c->analytics()->monthlyTrend($this->d('2026-11-01'), -3));

        $points = $this->c->analytics()->monthlyTrend($this->d('2026-11-15'), 2);
        self::assertSame(
            [['2026-11-01', 8, 1300000, null], ['2026-12-01', 1, 300000, 1300000]],
            array_map(fn ($p) => [$p->month->format('Y-m-d'), $p->reservationCount, $p->netRevenue, $p->previousNetRevenue], $points),
            'ayın ortasından başlayan istek ayın 1\'ine çekilir'
        );
    }

    public function testCityNetRevenueSumsToReportTotalNetRevenue(): void
    {
        $from = $this->d('2026-11-01');
        $to = $this->d('2026-11-30');
        $cityTotal = array_sum(array_map(
            fn ($c) => $c->netRevenue,
            $this->c->analytics()->cityPerformance($this->range('2026-11-01', '2026-12-01'))
        ));

        $report = $this->c->reportService()->build(null, $from, $to);

        self::assertSame($report->total->netRevenue, $cityTotal);
        self::assertSame(1300000, $cityTotal);
    }
}
