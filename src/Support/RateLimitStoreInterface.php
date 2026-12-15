<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Hız sınırı sayaçlarının deposu (sabit pencere). ER'deki tablolardan bağımsızdır; veri deposu kipine (JSON/MySQL)
 * bakmaksızın tek uygulaması vardır (FileRateLimitStore). Anahtar ham IP değil, IP'nin HMAC-SHA256 özetidir.
 */
interface RateLimitStoreInterface
{
    /**
     * Sayacı atomik olarak bir artırır; pencere bitmişse yeni pencere başlatır.
     *
     * @return array{count: int, resetAt: int} bu penceredeki istek sayısı (bu istek dahil) ve pencerenin bitiş zamanı (Unix)
     */
    public function hit(string $bucket, string $keyHash, int $windowSeconds, int $now): array;

    /** Tüm kovalarda süresi dolmuş kayıtları siler (bin/gorev.php); istek gelmeyen kovalar da temizlenir. @return int silinen kayıt */
    public function purge(int $now): int;
}
