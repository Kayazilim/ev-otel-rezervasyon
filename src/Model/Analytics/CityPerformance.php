<?php

declare(strict_types=1);

namespace App\Model\Analytics;

/**
 * Şehir bazlı performans satırı (okuma modeli, tabloya yazılmaz).
 * $rank gelir sıralamasıdır: RANK() OVER (ORDER BY net_gelir DESC); eşit gelirler aynı sırayı alır.
 */
final class CityPerformance
{
    public function __construct(
        public readonly string $city,
        public readonly int $propertyCount,
        public readonly int $nightsSold,
        public readonly int $netRevenue, // kuruş
        public readonly int $rank,
    ) {
    }
}
