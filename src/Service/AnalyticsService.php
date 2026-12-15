<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ValidationException;
use App\Model\Analytics\CityPerformance;
use App\Model\Analytics\MonthlyTrendPoint;
use App\Model\Analytics\PropertyCancellationCount;
use App\Repository\AnalyticsRepositoryInterface;
use App\Service\Dto\AnalyticsReport;
use App\Service\Dto\MonthlyTrendRow;
use App\Service\Dto\PropertyCancellationRow;
use App\Support\DateRange;
use App\Support\Money;
use DateTimeImmutable;

/**
 * Yönetici gelişmiş analizleri: şehir performansı, aylık trend, ilan bazında iptal/ret oranı ve müşteri segmenti.
 * Depo toplar ve pencere fonksiyonlarını (RANK, LAG, NTILE) çalıştırır; oranlar ve sıralama kuralları
 * (iş kuralı) yalnızca burada hesaplanır. Net gelir tanımı BR-30 ile aynıdır (ReportService).
 *
 * Eşikler (en az rezervasyon sayısı, listelenecek ilan/müşteri adedi, trend ay sayısı) servis parametresidir.
 */
final class AnalyticsService
{
    public function __construct(
        private readonly AnalyticsRepositoryInterface $analytics,
        private readonly int $minReservations = 3,
        private readonly int $topLimit = 10,
        private readonly int $trendMonths = 12,
        private readonly int $maxDays = 731,
    ) {
    }

    public function build(DateTimeImmutable $from, DateTimeImmutable $to): AnalyticsReport
    {
        if ($to < $from) {
            throw ValidationException::single('bitis', 'Bitiş tarihi başlangıçtan önce olamaz.');
        }
        if ($from->diff($to)->days > $this->maxDays) {
            throw ValidationException::single('bitis', 'Rapor dönemi en çok ' . $this->maxDays . ' gün olabilir.');
        }
        $period = new DateRange($from, $to->modify('+1 day'));
        $firstMonth = $to->modify('first day of this month')->modify('-' . ($this->trendMonths - 1) . ' month');

        return new AnalyticsReport(
            $from,
            $to,
            $this->sortCities($this->analytics->cityPerformance($period)),
            array_map($this->trendRow(...), $this->analytics->monthlyTrend($firstMonth, $this->trendMonths)),
            $this->topCancellations($this->analytics->propertyCancellations($period, $this->minReservations)),
            $this->analytics->customerSegments($period, $this->topLimit),
            $this->minReservations,
            $this->topLimit,
        );
    }

    /**
     * Önceki aya göre değişim (baz puan). Önceki ay yoksa (ilk ay) veya geliri 0 ise tanımsızdır: null (sıfıra bölme yok).
     */
    public function changeBp(int $current, ?int $previous): ?int
    {
        if ($previous === null || $previous === 0) {
            return null;
        }

        return Money::roundDiv(($current - $previous) * 10000, abs($previous));
    }

    /** Oran (baz puan); toplam 0 ise 0. */
    public function rateBp(int $part, int $total): int
    {
        return $total > 0 ? Money::roundDiv($part * 10000, $total) : 0;
    }

    private function trendRow(MonthlyTrendPoint $p): MonthlyTrendRow
    {
        return new MonthlyTrendRow($p->month, $p->reservationCount, $p->netRevenue, $p->previousNetRevenue, $this->changeBp($p->netRevenue, $p->previousNetRevenue));
    }

    /**
     * Gelir sırası, eşitlikte şehir adı (depodan bağımsız, tek sıralama kuralı).
     *
     * @param list<CityPerformance> $cities
     * @return list<CityPerformance>
     */
    private function sortCities(array $cities): array
    {
        usort($cities, fn (CityPerformance $a, CityPerformance $b): int => [$a->rank, mb_strtolower($a->city)] <=> [$b->rank, mb_strtolower($b->city)]);

        return $cities;
    }

    /**
     * İptal oranı en yüksek ilanlar: iptal/toplam azalan (çapraz çarpımla, bölmesiz), eşitte iptal sayısı, sonra ilan kimliği.
     *
     * @param list<PropertyCancellationCount> $counts
     * @return list<PropertyCancellationRow>
     */
    private function topCancellations(array $counts): array
    {
        usort($counts, fn (PropertyCancellationCount $a, PropertyCancellationCount $b): int => [$b->cancelled * $a->total, $b->cancelled, $a->propertyId]
            <=> [$a->cancelled * $b->total, $a->cancelled, $b->propertyId]);

        $rows = [];
        foreach (array_slice($counts, 0, max(0, $this->topLimit)) as $c) {
            $rows[] = new PropertyCancellationRow(
                $c->propertyId,
                $c->propertyName,
                $c->total,
                $c->cancelled,
                $c->rejected,
                $c->expired,
                $this->rateBp($c->cancelled, $c->total),
                $this->rateBp($c->rejected, $c->total),
            );
        }

        return $rows;
    }
}
