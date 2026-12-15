<?php

declare(strict_types=1);

namespace App\Model\Analytics;

use DateTimeImmutable;

/**
 * Aylık trend noktası (okuma modeli). $previousNetRevenue: LAG(net_gelir) OVER (ORDER BY ay);
 * ilk ayda null'dır. Değişim yüzdesi iş kuralıdır, AnalyticsService hesaplar.
 */
final class MonthlyTrendPoint
{
    public function __construct(
        public readonly DateTimeImmutable $month, // ayın ilk günü
        public readonly int $reservationCount,
        public readonly int $netRevenue,          // kuruş
        public readonly ?int $previousNetRevenue, // kuruş
    ) {
    }
}
