<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Analytics\CityPerformance;
use App\Model\Analytics\CustomerSegment;
use App\Model\Analytics\MonthlyTrendPoint;
use App\Model\Analytics\PropertyCancellationCount;
use App\Support\DateRange;
use DateTimeImmutable;

/**
 * Yönetici analiz sorguları (JOIN + GROUP BY + pencere fonksiyonu). Depo yalnızca okur ve toplar;
 * oranlar ve sıralama kuralları AnalyticsService'tedir. Net gelir tanımı BR-30 ile aynıdır:
 * girişi dönemde olan rezervasyonların başarılı ödemeleri − iadeler (ReservationRepositoryInterface::reportRows).
 * SQL karşılıkları database/sorgular/analiz-*.sql dosyalarındadır.
 */
interface AnalyticsRepositoryInterface
{
    /**
     * Şehir bazında ilan sayısı, satılan gece (Onaylandı + Tamamlandı, dönemle kesişen), net gelir ve gelir sırası.
     * Sıra: RANK() OVER (ORDER BY net_gelir DESC); çıktı sıraya, sonra şehir adına göre.
     *
     * @return list<CityPerformance>
     */
    public function cityPerformance(DateRange $period): array;

    /**
     * $firstMonth'tan başlayan $months ay; ayın rezervasyon sayısı (girişi o ayda) ve net geliri.
     * Rezervasyonsuz aylar da 0 ile gelir; önceki ay geliri LAG() ile, ilk ayda null.
     *
     * @return list<MonthlyTrendPoint>
     */
    public function monthlyTrend(DateTimeImmutable $firstMonth, int $months): array;

    /**
     * Girişi dönemde olan rezervasyonların ilan bazında durum sayıları; yalnızca en az
     * $minReservations rezervasyonu olan ilanlar, ilan kimliğine göre.
     *
     * @return list<PropertyCancellationCount>
     */
    public function propertyCancellations(DateRange $period, int $minReservations): array;

    /**
     * Dönemde girişi olan müşteriler arasında en çok harcayan $limit müşteri; NTILE(4) çeyreği tüm
     * dönem müşterileri üzerinden hesaplanır. Sıra: harcama azalan, eşitte müşteri kimliği artan.
     *
     * @return list<CustomerSegment>
     */
    public function customerSegments(DateRange $period, int $limit): array;
}
