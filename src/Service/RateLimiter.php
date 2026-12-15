<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\TooManyRequestsException;
use App\Support\ClockInterface;
use App\Support\RateLimitStoreInterface;

/**
 * IP bazlı sabit pencere hız sınırı (NFR-15, OWASP A04/A07). Girişte e-posta bazlı kilide ek bir katmandır.
 * Sınırlar config/app.php 'hiz_siniri' içinde kova => [istek, saniye]; tanımsız kova sınırsızdır.
 * Ham IP saklanmaz: kayıt anahtarı IP'nin gizli tuzla HMAC-SHA256 özetidir (takma adlı; tuzsuz özet IPv4 uzayında
 * geri çözülebilirdi). Tuz yoksa/sızarsa IP'ler yine de kişisel veri sayılır. IPv6 /64 önekine indirgenir.
 */
final class RateLimiter
{
    /** @param array<string, array{int, int}> $limits kova => [pencere başına en çok istek, pencere süresi (sn)] */
    public function __construct(
        private readonly RateLimitStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly array $limits,
        private readonly string $secret = '',
    ) {
    }

    /**
     * IPv6 adresleri /64 önekine indirgenir (bir saldırgan tek /64 içinde sınırsız adres kullanabilir);
     * IPv4 ve çözülemeyen değerler olduğu gibi kalır.
     */
    public static function normalizeIp(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }
        if (str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) {
            $v4 = inet_ntop(substr($packed, 12));

            return $v4 === false ? $ip : $v4; // IPv4'e eşlenmiş adres
        }

        return (string) inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /** İsteği sayar; sınır aşılmışsa TooManyRequestsException (429) fırlatır. */
    public function hit(string $bucket, string $clientIp): void
    {
        if (!isset($this->limits[$bucket])) {
            return;
        }
        [$max, $window] = $this->limits[$bucket];
        $now = $this->clock->now()->getTimestamp();
        $state = $this->store->hit($bucket, hash_hmac('sha256', self::normalizeIp($clientIp), $this->secret), $window, $now);
        if ($state['count'] > $max) {
            throw new TooManyRequestsException(max(1, $state['resetAt'] - $now));
        }
    }
}
