<?php

declare(strict_types=1);

namespace App\Model\Analytics;

/** İlan bazında rezervasyon durum sayıları (okuma modeli); oranları AnalyticsService hesaplar. */
final class PropertyCancellationCount
{
    public function __construct(
        public readonly int $propertyId,
        public readonly string $propertyName,
        public readonly int $total,
        public readonly int $cancelled,
        public readonly int $rejected,
        public readonly int $expired,
    ) {
    }
}
