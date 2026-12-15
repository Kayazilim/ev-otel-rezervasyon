<?php

declare(strict_types=1);

namespace App\Repository\Json;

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
 * Yönetici analizleri, JSON deposunda bellekte. MySqlAnalyticsRepository'deki JOIN'li SQL'lerle aynı sonucu
 * verir (pencere fonksiyonları RANK, LAG ve NTILE burada elle uygulanır); eşitlik MySqlAnalyticsTest ile denetlenir.
 */
final class JsonAnalyticsRepository implements AnalyticsRepositoryInterface
{
    private const QUARTILES = 4;

    public function __construct(private readonly JsonDatabase $db)
    {
    }

    public function cityPerformance(DateRange $period): array
    {
        $from = $period->checkIn->format('Y-m-d');
        $to = $period->checkOut->format('Y-m-d');
        $net = $this->netByReservation();

        $unitsByProperty = [];
        foreach ($this->db->select('bookable_units') as $unit) {
            $unitsByProperty[Row::int($unit, 'property_id')][] = Row::int($unit, 'id');
        }
        $cityOfUnit = [];
        $cities = [];
        foreach ($this->db->select('properties') as $property) {
            $city = Row::string($property, 'city');
            $cities[$city] ??= ['properties' => [], 'nights' => 0, 'net' => 0];
            if (in_array($property['status'], ['aktif', 'pasif'], true)) {
                $cities[$city]['properties'][Row::int($property, 'id')] = true;
            }
            foreach ($unitsByProperty[Row::int($property, 'id')] ?? [] as $unitId) {
                $cityOfUnit[$unitId] = $city;
            }
        }
        foreach ($this->db->select('reservations', fn (array $r): bool => $r['check_in'] < $to && $r['check_out'] > $from) as $r) {
            $city = $cityOfUnit[Row::int($r, 'unit_id')] ?? null;
            if ($city === null) {
                continue;
            }
            if (in_array($r['status'], ['onaylandi', 'tamamlandi'], true)) {
                $cities[$city]['nights'] += (new DateRange(Row::date($r, 'check_in'), Row::date($r, 'check_out')))->overlapNights($period);
            }
            if ($r['check_in'] >= $from && $r['check_in'] < $to) {
                $cities[$city]['net'] += $net[Row::int($r, 'id')] ?? 0;
            }
        }

        $rows = [];
        foreach ($cities as $city => $data) {
            // RANK() OVER (ORDER BY net_gelir DESC): kendisinden yüksek gelirli şehir sayısı + 1
            $higher = count(array_filter($cities, fn (array $other): bool => $other['net'] > $data['net']));
            $rows[] = new CityPerformance((string) $city, count($data['properties']), $data['nights'], $data['net'], $higher + 1);
        }
        usort($rows, fn (CityPerformance $a, CityPerformance $b): int => [$a->rank, $a->city] <=> [$b->rank, $b->city]);

        return $rows;
    }

    public function monthlyTrend(DateTimeImmutable $firstMonth, int $months): array
    {
        if ($months < 1) {
            return [];
        }
        $firstMonth = $firstMonth->modify('first day of this month');
        $net = $this->netByReservation();
        $reservations = $this->db->select('reservations');
        $points = [];
        $previous = null; // LAG(net_gelir): ilk ayda null
        for ($i = 0; $i < $months; $i++) {
            $start = $firstMonth->modify('+' . $i . ' month');
            $startText = $start->format('Y-m-d');
            $endText = $start->modify('+1 month')->format('Y-m-d');
            $count = 0;
            $sum = 0;
            foreach ($reservations as $r) {
                if ($r['check_in'] >= $startText && $r['check_in'] < $endText) {
                    $count++;
                    $sum += $net[Row::int($r, 'id')] ?? 0;
                }
            }
            $points[] = new MonthlyTrendPoint($start, $count, $sum, $previous);
            $previous = $sum;
        }

        return $points;
    }

    public function propertyCancellations(DateRange $period, int $minReservations): array
    {
        $from = $period->checkIn->format('Y-m-d');
        $to = $period->checkOut->format('Y-m-d');
        $propertyOfUnit = [];
        foreach ($this->db->select('bookable_units') as $unit) {
            $propertyOfUnit[Row::int($unit, 'id')] = Row::int($unit, 'property_id');
        }
        $names = [];
        foreach ($this->db->select('properties') as $property) {
            $names[Row::int($property, 'id')] = Row::string($property, 'name');
        }

        $counts = [];
        foreach ($this->db->select('reservations', fn (array $r): bool => $r['check_in'] >= $from && $r['check_in'] < $to) as $r) {
            $propertyId = $propertyOfUnit[Row::int($r, 'unit_id')] ?? null;
            if ($propertyId === null) {
                continue;
            }
            $counts[$propertyId] ??= ['total' => 0, 'iptal_edildi' => 0, 'reddedildi' => 0, 'suresi_doldu' => 0];
            $counts[$propertyId]['total']++;
            if (isset($counts[$propertyId][$r['status']])) {
                $counts[$propertyId][$r['status']]++;
            }
        }
        ksort($counts);

        $rows = [];
        foreach ($counts as $propertyId => $c) {
            if ($c['total'] >= $minReservations) {
                $rows[] = new PropertyCancellationCount($propertyId, $names[$propertyId] ?? '', $c['total'], $c['iptal_edildi'], $c['reddedildi'], $c['suresi_doldu']);
            }
        }

        return $rows;
    }

    public function customerSegments(DateRange $period, int $limit): array
    {
        $from = $period->checkIn->format('Y-m-d');
        $to = $period->checkOut->format('Y-m-d');
        $net = $this->netByReservation();
        $names = [];
        foreach ($this->db->select('users') as $user) {
            $names[Row::int($user, 'id')] = Row::string($user, 'first_name') . ' ' . Row::string($user, 'last_name');
        }

        $customers = [];
        foreach ($this->db->select('reservations', fn (array $r): bool => $r['check_in'] >= $from && $r['check_in'] < $to) as $r) {
            $id = Row::int($r, 'customer_id');
            $c = $customers[$id] ?? ['count' => 0, 'done' => 0, 'spent' => 0, 'first' => $r['check_in'], 'last' => $r['check_in']];
            $c['count']++;
            $c['done'] += $r['status'] === 'tamamlandi' ? 1 : 0;
            $c['spent'] += $net[Row::int($r, 'id')] ?? 0;
            $c['first'] = min($c['first'], $r['check_in']);
            $c['last'] = max($c['last'], $r['check_in']);
            $customers[$id] = $c;
        }
        // ORDER BY harcama DESC, musteri_id (hem NTILE hem çıktı sırası)
        uksort($customers, fn (int $a, int $b): int => [$customers[$b]['spent'], $a] <=> [$customers[$a]['spent'], $b]);

        $rows = [];
        $total = count($customers);
        $position = 0;
        foreach ($customers as $id => $c) {
            $rows[] = new CustomerSegment(
                $id,
                $names[$id] ?? '',
                $c['count'],
                $c['done'],
                $c['spent'],
                DateRange::parseDate((string) $c['first']),
                DateRange::parseDate((string) $c['last']),
                self::ntile($position++, $total),
            );
        }

        return array_slice($rows, 0, max(0, $limit));
    }

    /**
     * NTILE(4): $total satır 4 gruba bölünür; kalan satırlar ilk gruplara birer fazla düşer (MySQL ile aynı).
     */
    private static function ntile(int $position, int $total): int
    {
        $size = intdiv($total, self::QUARTILES);
        $extra = $total % self::QUARTILES;
        $bigGroupRows = $extra * ($size + 1);
        if ($position < $bigGroupRows) {
            return intdiv($position, $size + 1) + 1;
        }

        return $extra + intdiv($position - $bigGroupRows, max(1, $size)) + 1;
    }

    /**
     * Rezervasyon başına net tutar (kuruş): tahsil edilmiş ödemeler − iadeler (BR-30; payments LEFT JOIN karşılığı).
     *
     * @return array<int, int>
     */
    private function netByReservation(): array
    {
        $captured = array_map(fn (PaymentStatus $s): string => $s->value, PaymentStatus::captured());
        $net = [];
        foreach ($this->db->select('payments', fn (array $p): bool => in_array($p['status'], $captured, true)) as $payment) {
            $id = Row::int($payment, 'reservation_id');
            $net[$id] = ($net[$id] ?? 0) + Row::decimal($payment, 'amount') - Row::decimal($payment, 'refund_amount');
        }

        return $net;
    }
}
