<?php

declare(strict_types=1);

namespace App\Repository\MySql;

use App\Model\Analytics\CityPerformance;
use App\Model\Analytics\CustomerSegment;
use App\Model\Analytics\MonthlyTrendPoint;
use App\Model\Analytics\PropertyCancellationCount;
use App\Model\PaymentStatus;
use App\Repository\AnalyticsRepositoryInterface;
use App\Support\DateRange;
use App\Support\Row;
use DateTimeImmutable;

/**
 * Yönetici analizleri: her biri tek bir SQL (JOIN + GROUP BY + MySQL 8 pencere fonksiyonu, hazırlıklı ifade).
 * Okunabilir karşılıkları database/sorgular/analiz-*.sql dosyalarındadır; MySqlAnalyticsTest ikisinin aynı
 * sonucu verdiğini denetler. Net gelir (BR-30): girişi dönemde olan rezervasyonların başarılı ödemeleri − iadeler.
 */
final class MySqlAnalyticsRepository extends MySqlRepository implements AnalyticsRepositoryInterface
{
    public function cityPerformance(DateRange $period): array
    {
        $in = $this->capturedPlaceholders();
        $from = $period->checkIn->format('Y-m-d');
        $to = $period->checkOut->format('Y-m-d');
        $sql = "WITH sehir AS (
                    SELECT MIN(pr.city) AS sehir,
                           COUNT(DISTINCT CASE WHEN pr.status IN ('aktif', 'pasif') THEN pr.id END) AS ilan_sayisi,
                           COALESCE(SUM(CASE WHEN r.status IN ('onaylandi', 'tamamlandi')
                                             THEN DATEDIFF(LEAST(r.check_out, CAST(? AS DATE)), GREATEST(r.check_in, CAST(? AS DATE))) END), 0) AS satilan_gece,
                           COALESCE(SUM(CASE WHEN r.check_in >= CAST(? AS DATE) AND r.check_in < CAST(? AS DATE) THEN o.odenen - o.iade END), 0) AS net_gelir
                    FROM properties pr
                    LEFT JOIN bookable_units u ON u.property_id = pr.id
                    LEFT JOIN reservations r ON r.unit_id = u.id AND r.check_in < CAST(? AS DATE) AND r.check_out > CAST(? AS DATE)
                    LEFT JOIN (" . $this->paymentTotals($in) . ") o ON o.reservation_id = r.id
                    GROUP BY pr.city COLLATE utf8mb4_bin
                )
                SELECT sehir, ilan_sayisi, satilan_gece, net_gelir,
                       RANK() OVER (ORDER BY net_gelir DESC) AS gelir_sirasi
                FROM sehir
                ORDER BY gelir_sirasi, sehir";
        $params = [$to, $from, $from, $to, $to, $from, ...$this->captured(), ...$this->captured()];

        return $this->many($sql, $params, fn (array $r): CityPerformance => new CityPerformance(
            Row::string($r, 'sehir'),
            Row::int($r, 'ilan_sayisi'),
            Row::int($r, 'satilan_gece'),
            Row::decimal($r, 'net_gelir'),
            Row::int($r, 'gelir_sirasi'),
        ));
    }

    public function monthlyTrend(DateTimeImmutable $firstMonth, int $months): array
    {
        if ($months < 1) {
            return [];
        }
        $firstMonth = $firstMonth->modify('first day of this month');
        $in = $this->capturedPlaceholders();
        // Tek aralık taraması (ix_reservations_checkin); aylar özyinelemeli listeyle birleştirilir.
        $sql = "WITH RECURSIVE donem_ozet AS (
                    SELECT CAST(DATE_FORMAT(r.check_in, '%Y-%m-01') AS DATE) AS ay,
                           COUNT(r.id) AS rezervasyon,
                           COALESCE(SUM(o.odenen - o.iade), 0) AS net_gelir
                    FROM reservations r
                    LEFT JOIN (" . $this->paymentTotals($in) . ") o ON o.reservation_id = r.id
                    WHERE r.check_in >= CAST(? AS DATE)
                      AND r.check_in < DATE_ADD(CAST(? AS DATE), INTERVAL ? MONTH)
                    GROUP BY CAST(DATE_FORMAT(r.check_in, '%Y-%m-01') AS DATE)
                ),
                aylar (ay, sira) AS (
                    SELECT CAST(? AS DATE), 1
                    UNION ALL
                    SELECT DATE_ADD(ay, INTERVAL 1 MONTH), sira + 1 FROM aylar WHERE sira < ?
                ),
                aylik AS (
                    SELECT a.ay, COALESCE(d.rezervasyon, 0) AS rezervasyon, COALESCE(d.net_gelir, 0) AS net_gelir
                    FROM aylar a
                    LEFT JOIN donem_ozet d ON d.ay = a.ay
                )
                SELECT ay, rezervasyon, net_gelir, LAG(net_gelir) OVER (ORDER BY ay) AS onceki_net_gelir
                FROM aylik
                ORDER BY ay";
        $first = $firstMonth->format('Y-m-d');
        $params = [...$this->captured(), ...$this->captured(), $first, $first, $months, $first, $months];

        return $this->many($sql, $params, fn (array $r): MonthlyTrendPoint => new MonthlyTrendPoint(
            Row::date($r, 'ay'),
            Row::int($r, 'rezervasyon'),
            Row::decimal($r, 'net_gelir'),
            Row::nullableDecimal($r, 'onceki_net_gelir'),
        ));
    }

    public function propertyCancellations(DateRange $period, int $minReservations): array
    {
        $sql = "SELECT pr.id AS ilan_id, pr.name AS ilan, COUNT(*) AS toplam,
                       SUM(CASE WHEN r.status = 'iptal_edildi' THEN 1 ELSE 0 END) AS iptal,
                       SUM(CASE WHEN r.status = 'reddedildi' THEN 1 ELSE 0 END) AS ret,
                       SUM(CASE WHEN r.status = 'suresi_doldu' THEN 1 ELSE 0 END) AS suresi_dolan
                FROM reservations r
                JOIN bookable_units u ON u.id = r.unit_id
                JOIN properties pr ON pr.id = u.property_id
                WHERE r.check_in >= CAST(? AS DATE) AND r.check_in < CAST(? AS DATE)
                GROUP BY pr.id, pr.name
                HAVING COUNT(*) >= ?
                ORDER BY pr.id";
        $params = [$period->checkIn->format('Y-m-d'), $period->checkOut->format('Y-m-d'), $minReservations];

        return $this->many($sql, $params, fn (array $r): PropertyCancellationCount => new PropertyCancellationCount(
            Row::int($r, 'ilan_id'),
            Row::string($r, 'ilan'),
            Row::int($r, 'toplam'),
            Row::int($r, 'iptal'),
            Row::int($r, 'ret'),
            Row::int($r, 'suresi_dolan'),
        ));
    }

    public function customerSegments(DateRange $period, int $limit): array
    {
        $in = $this->capturedPlaceholders();
        $sql = "WITH musteri AS (
                    SELECT c.id AS musteri_id, CONCAT(c.first_name, ' ', c.last_name) AS ad_soyad,
                           COUNT(*) AS rezervasyon,
                           SUM(CASE WHEN r.status = 'tamamlandi' THEN 1 ELSE 0 END) AS tamamlanan,
                           COALESCE(SUM(o.odenen - o.iade), 0) AS harcama,
                           MIN(r.check_in) AS ilk_giris, MAX(r.check_in) AS son_giris
                    FROM reservations r
                    JOIN users c ON c.id = r.customer_id
                    LEFT JOIN (" . $this->paymentTotals($in) . ") o ON o.reservation_id = r.id
                    WHERE r.check_in >= CAST(? AS DATE) AND r.check_in < CAST(? AS DATE)
                    GROUP BY c.id, c.first_name, c.last_name
                )
                SELECT musteri_id, ad_soyad, rezervasyon, tamamlanan, harcama, ilk_giris, son_giris,
                       NTILE(4) OVER (ORDER BY harcama DESC, musteri_id) AS ceyrek
                FROM musteri
                ORDER BY harcama DESC, musteri_id
                LIMIT ?";
        $params = [...$this->captured(), ...$this->captured(), $period->checkIn->format('Y-m-d'), $period->checkOut->format('Y-m-d'), max(0, $limit)];

        return $this->many($sql, $params, fn (array $r): CustomerSegment => new CustomerSegment(
            Row::int($r, 'musteri_id'),
            Row::string($r, 'ad_soyad'),
            Row::int($r, 'rezervasyon'),
            Row::int($r, 'tamamlanan'),
            Row::decimal($r, 'harcama'),
            Row::date($r, 'ilk_giris'),
            Row::date($r, 'son_giris'),
            Row::int($r, 'ceyrek'),
        ));
    }

    /** @return list<string> tahsil edilmiş sayılan ödeme durumları (ReportRows ile aynı liste) */
    private function captured(): array
    {
        return array_map(fn (PaymentStatus $s): string => $s->value, PaymentStatus::captured());
    }

    private function capturedPlaceholders(): string
    {
        return self::placeholders($this->captured());
    }

    /** Rezervasyon başına tahsil edilen ödeme ve iade (çoğalmayı önlemek için ayrı toplanır). */
    private function paymentTotals(string $in): string
    {
        return "SELECT reservation_id,
                       SUM(CASE WHEN status IN ($in) THEN amount ELSE 0 END) AS odenen,
                       SUM(CASE WHEN status IN ($in) THEN refund_amount ELSE 0 END) AS iade
                FROM payments
                GROUP BY reservation_id";
    }
}
