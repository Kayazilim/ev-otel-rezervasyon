<?php

declare(strict_types=1);

namespace App\Exception;

/** IP başına hız sınırı aşıldı (NFR-15, OWASP A04/A07): HTTP 429 + Retry-After. */
final class TooManyRequestsException extends AppException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));
        parent::__construct('Kısa sürede çok fazla istek gönderdiniz. Lütfen ' . $minutes . ' dakika sonra tekrar deneyin.');
    }
}
