<?php

declare(strict_types=1);

namespace App\Service\Dto;

use App\Model\Analytics\CityPerformance;
use App\Model\Analytics\CustomerSegment;
use DateTimeImmutable;

/** Yönetici gelişmiş analiz raporu (dört analiz, aynı dönem). */
final class AnalyticsReport
{
    /**
     * @param list<CityPerformance> $cities
     * @param list<MonthlyTrendRow> $trend
     * @param list<PropertyCancellationRow> $cancellations
     * @param list<CustomerSegment> $customers
     */
    public function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly array $cities,
        public readonly array $trend,
        public readonly array $cancellations,
        public readonly array $customers,
        public readonly int $minReservations,
        public readonly int $topLimit = 10,
    ) {
    }
}
