<?php

declare(strict_types=1);

namespace App\Service\Dto;

/** İlan bazında iptal/ret satırı; oranlar baz puan (2500 = %25), toplam rezervasyona göre. */
final class PropertyCancellationRow
{
    public function __construct(
        public readonly int $propertyId,
        public readonly string $propertyName,
        public readonly int $total,
        public readonly int $cancelled,
        public readonly int $rejected,
        public readonly int $expired,
        public readonly int $cancelBp,
        public readonly int $rejectBp,
    ) {
    }
}
