<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Exception\ValidationException;
use App\Model\Analytics\CityPerformance;
use App\Model\Analytics\MonthlyTrendPoint;
use App\Model\Analytics\PropertyCancellationCount;
use App\Service\AnalyticsService;
use App\Support\DateRange;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemory\InMemoryAnalyticsRepository;

/** Yönetici analizlerinin iş kuralları (oran, değişim %, sıralama) elle hesaplanmış küçük verilerle; depo sahtedir. */
#[Group('FR-30')]
#[Group('BR-30')]
#[Group('FR-47')]
final class AnalyticsServiceTest extends TestCase
{
    private InMemoryAnalyticsRepository $repo;
    private AnalyticsService $service;

    protected function setUp(): void
    {
        $this->repo = new InMemoryAnalyticsRepository();
        $this->service = new AnalyticsService($this->repo, minReservations: 3, topLimit: 3, trendMonths: 12);
    }

    private function d(string $ymd): \DateTimeImmutable
    {
        return DateRange::parseDate($ymd);
    }

    private function build(): \App\Service\Dto\AnalyticsReport
    {
        return $this->service->build($this->d('2026-11-01'), $this->d('2026-11-30'));
    }

    public function testChangeIsUndefinedForFirstMonthAndZeroPreviousRevenue(): void
    {
        self::assertNull($this->service->changeBp(100000, null), 'LAG ilk ayda null');
        self::assertNull($this->service->changeBp(100000, 0), 'sıfıra bölme yok');
        self::assertNull($this->service->changeBp(0, 0));
    }

    public function testChangeIsComputedInBasisPointsAndRoundedHalfUp(): void
    {
        self::assertSame(5000, $this->service->changeBp(150000, 100000), '+%50');
        self::assertSame(-2500, $this->service->changeBp(75000, 100000), '-%25');
        self::assertSame(-10000, $this->service->changeBp(0, 100000), 'gelir sıfıra düştü: -%100');
        self::assertSame(3333, $this->service->changeBp(4, 3), '(4-3)/3 = %33,33');
        self::assertSame(0, $this->service->changeBp(100000, 100000));
    }

    public function testTrendRowsCarryChangeAndWindowEndsAtPeriodEndMonth(): void
    {
        $this->repo->trend = [
            new MonthlyTrendPoint($this->d('2026-09-01'), 2, 0, null),
            new MonthlyTrendPoint($this->d('2026-10-01'), 3, 200000, 0),
            new MonthlyTrendPoint($this->d('2026-11-01'), 4, 300000, 200000),
        ];
        $report = $this->build();

        self::assertSame('2025-12-01', $this->repo->firstMonth?->format('Y-m-d'), 'son 12 ay: Aralık 2025 - Kasım 2026');
        self::assertSame(12, $this->repo->months);
        self::assertSame([null, null, 5000], array_map(fn ($r) => $r->changeBp, $report->trend));
        self::assertSame(200000, $report->trend[2]->previousNetRevenue);
    }

    public function testCancellationsAreRankedByRateNotByCountAndLimited(): void
    {
        $this->repo->cancellations = [
            new PropertyCancellationCount(1, 'A', 10, 3, 0, 0), // %30
            new PropertyCancellationCount(2, 'B', 4, 2, 1, 0),  // %50, ret %25
            new PropertyCancellationCount(3, 'C', 100, 20, 0, 5), // %20 (en çok iptal sayısı ama oranı düşük)
            new PropertyCancellationCount(4, 'D', 8, 4, 0, 0),  // %50: B ile eşit oran, iptal sayısı fazla
            new PropertyCancellationCount(5, 'E', 3, 0, 0, 3),  // %0
        ];
        $report = $this->build();

        self::assertSame(3, $this->repo->minReservations, 'en az rezervasyon eşiği depoya iletilir');
        self::assertSame(['D', 'B', 'A'], array_map(fn ($r) => $r->propertyName, $report->cancellations), 'oran, eşitte iptal sayısı; en çok 3');
        self::assertSame([5000, 5000, 3000], array_map(fn ($r) => $r->cancelBp, $report->cancellations));
        self::assertSame(2500, $report->cancellations[1]->rejectBp);
    }

    public function testCancellationTiesFallBackToPropertyIdAndZeroTotalIsSafe(): void
    {
        $this->repo->cancellations = [
            new PropertyCancellationCount(9, 'Z', 4, 2, 0, 0),
            new PropertyCancellationCount(7, 'Y', 4, 2, 0, 0),
            new PropertyCancellationCount(8, 'X', 0, 0, 0, 0), // total 0 olamaz ama bölme güvenli olmalı
        ];
        $report = $this->build();

        self::assertSame([7, 9, 8], array_map(fn ($r) => $r->propertyId, $report->cancellations));
        self::assertSame(0, $this->service->rateBp(0, 0));
        self::assertSame(0, $report->cancellations[2]->cancelBp);
    }

    public function testCitiesWithEqualRevenueShareRankAndAreOrderedByName(): void
    {
        $this->repo->cities = [
            new CityPerformance('Rize', 1, 0, 0, 2),
            new CityPerformance('Trabzon', 2, 5, 900000, 1),
            new CityPerformance('Ordu', 1, 0, 0, 2),
        ];
        $report = $this->build();

        self::assertSame(['Trabzon', 'Ordu', 'Rize'], array_map(fn ($c) => $c->city, $report->cities));
        self::assertSame([1, 2, 2], array_map(fn ($c) => $c->rank, $report->cities), 'RANK: eşit gelir aynı sıra');
    }

    public function testCustomerLimitIsPassedToRepository(): void
    {
        $this->build();
        self::assertSame(3, $this->repo->limit);
        self::assertSame('2026-12-01', $this->repo->period === null ? null : $this->repo->period->checkOut->format('Y-m-d'), 'dönem yarı açık: bitiş günü dahil');
    }

    public function testInvalidPeriodIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->build($this->d('2026-11-30'), $this->d('2026-11-01'));
    }

    public function testPeriodLongerThanTwoYearsIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->build($this->d('2020-01-01'), $this->d('2026-11-01'));
    }
}
