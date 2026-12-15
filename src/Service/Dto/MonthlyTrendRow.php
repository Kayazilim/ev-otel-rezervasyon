<?php

declare(strict_types=1);

namespace App\Service\Dto;

use DateTimeImmutable;

/** Aylık trend satırı; $changeBp önceki aya göre net gelir değişimi (baz puan, 1250 = %12,5), önceki ay yok veya 0 ise null. */
final class MonthlyTrendRow
{
    public function __construct(
        public readonly DateTimeImmutable $month,
        public readonly int $reservationCount,
        public readonly int $netRevenue,
        public readonly ?int $previousNetRevenue,
        public readonly ?int $changeBp,
    ) {
    }
}
