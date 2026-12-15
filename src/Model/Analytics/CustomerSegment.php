<?php

declare(strict_types=1);

namespace App\Model\Analytics;

use DateTimeImmutable;

/**
 * Müşteri segmenti satırı (okuma modeli). E-posta bilinçli olarak yoktur.
 * $quartile: NTILE(4) OVER (ORDER BY harcama DESC); 1 = en çok harcayan çeyrek, 4 = en az.
 */
final class CustomerSegment
{
    public function __construct(
        public readonly int $customerId,
        public readonly string $name,
        public readonly int $reservationCount,
        public readonly int $completedStays,
        public readonly int $totalSpent, // kuruş (net: başarılı ödemeler − iadeler)
        public readonly DateTimeImmutable $firstCheckIn,
        public readonly DateTimeImmutable $lastCheckIn,
        public readonly int $quartile,
    ) {
    }
}
