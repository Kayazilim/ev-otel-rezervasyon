<?php

declare(strict_types=1);

namespace Tests\Support\InMemory;

use App\Model\Analytics\CityPerformance;
use App\Model\Analytics\CustomerSegment;
use App\Model\Analytics\MonthlyTrendPoint;
use App\Model\Analytics\PropertyCancellationCount;
use App\Repository\AnalyticsRepositoryInterface;
use App\Support\DateRange;
use DateTimeImmutable;

/** Sahte analiz deposu: önceden verilen satırları döndürür ve servisin çağrı parametrelerini kaydeder. */
final class InMemoryAnalyticsRepository implements AnalyticsRepositoryInterface
{
    /** @var list<CityPerformance> */
    public array $cities = [];
    /** @var list<MonthlyTrendPoint> */
    public array $trend = [];
    /** @var list<PropertyCancellationCount> */
    public array $cancellations = [];
    /** @var list<CustomerSegment> */
    public array $customers = [];

    public ?DateRange $period = null;
    public ?DateTimeImmutable $firstMonth = null;
    public ?int $months = null;
    public ?int $minReservations = null;
    public ?int $limit = null;

    public function cityPerformance(DateRange $period): array
    {
        $this->period = $period;

        return $this->cities;
    }

    public function monthlyTrend(DateTimeImmutable $firstMonth, int $months): array
    {
        $this->firstMonth = $firstMonth;
        $this->months = $months;

        return $this->trend;
    }

    public function propertyCancellations(DateRange $period, int $minReservations): array
    {
        $this->minReservations = $minReservations;

        return $this->cancellations;
    }

    public function customerSegments(DateRange $period, int $limit): array
    {
        $this->limit = $limit;

        return $this->customers;
    }
}
