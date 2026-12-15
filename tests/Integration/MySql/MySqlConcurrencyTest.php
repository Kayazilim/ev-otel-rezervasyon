<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Core\Container;
use App\Exception\BusyException;
use App\Exception\ConflictException;
use App\Exception\UniqueConstraintException;
use App\Exception\ValidationException;
use App\Model\BookableUnit;
use App\Model\BookingMode;
use App\Model\CancellationPolicy;
use App\Model\Reservation;
use App\Model\ReservationStatus;
use App\Model\Role;
use App\Repository\MySql\MySqlDatabase;
use DateTimeImmutable;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\AppTestCase;

/**
 * VT-07 (koşullu UPDATE + etkilenen satır sayısı) ve VT-08 (transaction, ROLLBACK, FOR UPDATE, kilit zaman aşımı)
 * için iki ayrı PDO bağlantısıyla gerçek eşzamanlılık sınamaları. Yalnızca MySQL ile koşar (JSON'da atlanır).
 * Tek süreçte çalıştığı için "yarış" açık işlem (uncommitted) ve sıralı COMMIT ile belirlenimli kurulur.
 */
#[Group('mysql')]
final class MySqlConcurrencyTest extends AppTestCase
{
    private BookableUnit $unit;
    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        if (!$this->usesMySql()) {
            self::markTestSkipped('MySQL testleri için: EVOTEL_TEST_STORAGE=mysql.');
        }
        $host = $this->user(Role::IlanSahibi);
        $this->customerId = (int) $this->user()->id;
        $this->unit = $this->unit((int) $this->property((int) $host->id)->id);
    }

    // ------------------------------------------------------------------ VT-07

    #[Group('VT-07')]
    #[Group('FR-15')]
    #[Group('NFR-05')]
    public function testUpdateStatusIfWithStaleExpectedStatusReturnsFalseAndLeavesRowUntouched(): void
    {
        $saved = $this->saveReservation('RZ-A1', 'a1');
        $id = (int) $saved->id;
        $other = $this->secondConnection();

        // Başka bağlantı durumu önce değiştirir.
        self::assertSame(1, $other->execute("UPDATE reservations SET status = 'onaylandi' WHERE id = ? AND status = 'beklemede'", [$id]));

        // Eski beklenen durumla çağrı: false, satır değişmez (ek alanlar da yazılmaz).
        $won = $this->c->reservations()->updateStatusIf($id, ReservationStatus::Beklemede, ReservationStatus::IptalEdildi, ['cancel_reason' => 'gecikmiş istek']);
        self::assertFalse($won);
        $row = $this->c->mysqlDatabase()->one('SELECT status, cancel_reason FROM reservations WHERE id = ?', [$id]);
        self::assertNotNull($row);
        self::assertSame('onaylandi', $row['status']);
        self::assertNull($row['cancel_reason']);

        // Aynı koşullu UPDATE'in ham etkilenen satır sayısı 0'dır (rowCount).
        self::assertSame(0, $this->c->mysqlDatabase()->execute("UPDATE reservations SET status = 'iptal_edildi' WHERE id = ? AND status = 'beklemede'", [$id]));
    }

    #[Group('VT-07')]
    #[Group('FR-15')]
    #[Group('NFR-05')]
    public function testOnlyOneOfTwoSequentialTransitionsFromSameStateSucceeds(): void
    {
        $id = (int) $this->saveReservation('RZ-A2', 'a2')->id;
        $second = new Container($this->c->settings, $this->clock); // ayrı PDO bağlantısı

        self::assertNotSame($this->c->mysqlDatabase()->pdo(), $second->mysqlDatabase()->pdo());
        $first = $this->c->reservations()->updateStatusIf($id, ReservationStatus::Beklemede, ReservationStatus::Onaylandi);
        $late = $second->reservations()->updateStatusIf($id, ReservationStatus::Beklemede, ReservationStatus::IptalEdildi);

        self::assertTrue($first);
        self::assertFalse($late);
        self::assertSame(ReservationStatus::Onaylandi, $this->c->reservations()->findById($id)?->status);
    }

    #[Group('VT-07')]
    #[Group('VT-08')]
    #[Group('FR-15')]
    #[Group('NFR-13')]
    public function testUncommittedWriterBlocksSecondWriterThenSecondGetsZeroAffectedRows(): void
    {
        $id = (int) $this->saveReservation('RZ-A3', 'a3')->id;
        $sql = "UPDATE reservations SET status = ? WHERE id = ? AND status = 'beklemede'";
        $second = $this->secondConnection(lockWaitSeconds: 1, retries: 0);
        $blocked = false;

        $this->c->mysqlDatabase()->transaction(function () use ($id, $sql, $second, &$blocked): void {
            self::assertSame(1, $this->c->mysqlDatabase()->execute($sql, ['onaylandi', $id])); // kilit alındı, COMMIT yok
            try {
                $second->execute($sql, ['iptal_edildi', $id]);
            } catch (PDOException $e) {
                $blocked = (int) ($e->errorInfo[1] ?? 0) === 1205; // Lock wait timeout exceeded
            }
        });
        self::assertTrue($blocked, 'Açık işlemin yazdığı satıra ikinci yazan bekler ve zaman aşımına uğrar');

        // COMMIT sonrası ikinci yazan satırı görür, koşul tutmaz: 0 satır.
        self::assertSame(0, $second->execute($sql, ['iptal_edildi', $id]));
        self::assertSame(ReservationStatus::Onaylandi, $this->c->reservations()->findById($id)?->status);
    }

    #[Group('VT-07')]
    #[Group('FR-15')]
    #[Group('FR-17')]
    #[Group('FR-41')]
    #[Group('NFR-05')]
    public function testHostApprovalVersusCustomerCancellationOnlyOneWins(): void
    {
        $hostId = (int) $this->user(Role::IlanSahibi)->id;
        $unit = $this->unit((int) $this->property($hostId, BookingMode::Onayli)->id, 1000, 2, '201');
        $reservation = $this->book($this->customerId, $unit, '2026-12-10', '2026-12-12');
        $number = $reservation->number;
        $id = (int) $reservation->id;
        $this->c->reservationService()->pay($number, $this->customerId, true);

        $hostSide = new Container($this->c->settings, $this->clock);     // ilan sahibinin bağlantısı
        $customerSide = new Container($this->c->settings, $this->clock); // müşterinin bağlantısı
        $stale = $hostSide->reservations()->findById($id); // ilan sahibi sayfayı Beklemede olarak açtı
        self::assertSame(ReservationStatus::Beklemede, $stale?->status);

        // Müşteri iptali önce COMMIT eder.
        $customerSide->reservationService()->cancelByCustomer($number, $this->customerId, 'Planlar değişti');

        // 1) Eski (stale) nesneyle durum makinesi: koşullu UPDATE 0 satır etkiler -> ConflictException.
        try {
            $hostSide->tx()->transactional(fn (): bool => $this->transitionStale($hostSide, $stale));
            self::fail('Kaybeden taraf ConflictException almalı');
        } catch (ConflictException $e) {
            self::assertStringContainsString('başka bir işlemle değişti', $e->getMessage());
        }

        // 2) Servis üzerinden onay: anlaşılır doğrulama istisnası.
        try {
            $hostSide->reservationService()->approve($number, $hostId);
            self::fail('Kaybeden taraf ValidationException almalı');
        } catch (ValidationException $e) {
            self::assertStringContainsString('Beklemede', implode(' ', $e->errors()));
        }

        // Tutarlılık: durum iptal, geceler serbest, denetimde onay geçişi yok, tek iptal geçişi var.
        $final = $this->c->reservations()->findById($id);
        self::assertSame(ReservationStatus::IptalEdildi, $final?->status);
        self::assertSame([], $this->c->reservations()->nightsOf($id));
        $transitions = [];
        foreach ($this->c->auditLogs()->all() as $log) {
            if ($log->entityId === $id && $log->action === 'durum_gecisi') {
                $transitions[] = ($log->oldValue ?? '-') . '>' . ($log->newValue ?? '-');
            }
        }
        sort($transitions);
        self::assertSame(['->beklemede', 'beklemede>iptal_edildi'], $transitions);
        self::assertNotContains('beklemede>onaylandi', $transitions);
    }

    // ------------------------------------------------------------------ VT-08

    #[Group('VT-08')]
    #[Group('FR-33')]
    #[Group('NFR-05')]
    public function testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges(): void
    {
        $this->saveReservation('RZ-B1', 'b1'); // 2026-11-10 gecesi dolu
        $range = $this->range('2026-11-09', '2026-11-11');
        $charges = $this->c->pricingService()->quote($this->unit, $range)->toCharges();
        self::assertNotSame([], $charges, 'Ön koşul: ücret kalemleri üretilmiş olmalı');

        try {
            $this->c->tx()->transactional(fn () => $this->c->reservations()->createWithNights(
                $this->reservation('RZ-B2', 'b2'),
                $charges,
                [$this->d('2026-11-09'), $this->d('2026-11-10')],
            ));
            self::fail('UNIQUE(unit_id, night_date) ihlali beklenirdi');
        } catch (UniqueConstraintException) {
            // beklenen
        }

        $db = $this->c->mysqlDatabase();
        self::assertSame(0, (int) $db->one('SELECT COUNT(*) AS n FROM reservations WHERE reservation_no = ?', ['RZ-B2'])['n']);
        self::assertSame(1, (int) $db->one('SELECT COUNT(*) AS n FROM reservations')['n']);
        self::assertSame(1, (int) $db->one('SELECT COUNT(*) AS n FROM reservation_nights')['n'], '2026-11-09 gecesi de geri alındı');
        self::assertSame(0, (int) $db->one('SELECT COUNT(*) AS n FROM reservation_charges')['n'], 'Ücret kalemleri geri alındı');
    }

    #[Group('VT-08')]
    #[Group('FR-33')]
    public function testConnectionIsReadyForNewTransactionAfterExceptionInsideTransaction(): void
    {
        $db = $this->c->mysqlDatabase();
        $message = null;
        try {
            $db->transaction(function (): void {
                $this->c->reservations()->createWithNights($this->reservation('RZ-C1', 'c1'), [], [$this->d('2026-11-10')]);
                throw new RuntimeException('işlem ortasında hata');
            });
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        }

        self::assertSame('işlem ortasında hata', $message, 'İstisna dışarı iletilmeli');
        self::assertFalse($db->inTransaction());
        self::assertFalse($db->pdo()->inTransaction(), 'Açık transaction kalmamalı');
        self::assertSame(0, (int) $db->one('SELECT COUNT(*) AS n FROM reservations')['n'], 'ROLLBACK ile hiçbir satır kalmadı');

        $saved = $db->transaction(fn () => $this->c->reservations()->createWithNights($this->reservation('RZ-C2', 'c2'), [], [$this->d('2026-11-10')]));
        self::assertNotNull($saved->id);
        self::assertSame(1, (int) $db->one('SELECT COUNT(*) AS n FROM reservation_nights')['n']);
    }

    #[Group('VT-08')]
    #[Group('FR-11')]
    #[Group('NFR-13')]
    public function testSecondConnectionWaitsOnSameUnitLockButNotOnAnotherUnitAndGetsLockAfterCommit(): void
    {
        $unitId = (int) $this->unit->id;
        $otherUnitId = (int) $this->unit($this->unit->propertyId, 1000, 2, '102')->id;
        $holder = $this->secondConnection();
        $waiter = $this->secondConnection(lockWaitSeconds: 1, retries: 0);
        $lock = 'SELECT id FROM bookable_units WHERE id = ? FOR UPDATE';

        $holder->pdo()->beginTransaction();
        try {
            $holder->one($lock, [$unitId]);

            // Aynı birim: bekler, zaman aşımında BusyException.
            $t = microtime(true);
            try {
                $waiter->transaction(fn () => $waiter->one($lock, [$unitId]));
                self::fail('Aynı birim için kilit beklenmeli (BusyException)');
            } catch (BusyException) {
                self::assertGreaterThanOrEqual(0.9, microtime(true) - $t, 'Kilidi beklemiş olmalı');
            }

            // Farklı birim: beklemez.
            $t = microtime(true);
            self::assertNotNull($waiter->transaction(fn () => $waiter->one($lock, [$otherUnitId])));
            self::assertLessThan(0.8, microtime(true) - $t, 'Farklı birim kilidi beklememeli');
        } finally {
            $holder->pdo()->commit();
        }

        // Birinci COMMIT edince ikinci kilidi alır.
        $t = microtime(true);
        $row = $waiter->transaction(fn () => $waiter->one($lock, [$unitId]));
        self::assertSame($unitId, (int) ($row['id'] ?? 0));
        self::assertLessThan(0.8, microtime(true) - $t);
    }

    #[Group('VT-08')]
    #[Group('FR-34')]
    #[Group('CS-05')]
    #[Group('NFR-05')]
    public function testLazyExpiryUnderUnitLockExpiresStaleHoldAndFreesNightsForNewBooking(): void
    {
        $stale = $this->saveReservation('RZ-D1', 'd1', $this->clock->now()->modify('-1 minute'));
        $staleId = (int) $stale->id;
        self::assertCount(1, $this->c->reservations()->nightsOf($staleId));
        $newCustomer = (int) $this->user()->id;

        $fresh = $this->book($newCustomer, $this->unit, '2026-11-10', '2026-11-11'); // create(): lockUnit + lazy expiry

        self::assertSame(ReservationStatus::SuresiDoldu, $this->c->reservations()->findById($staleId)?->status);
        self::assertSame([], $this->c->reservations()->nightsOf($staleId), 'Süresi dolan kaydın geceleri serbest kaldı');
        self::assertSame(ReservationStatus::Beklemede, $fresh->status);
        self::assertCount(1, $this->c->reservations()->nightsOf((int) $fresh->id));
        self::assertCount(1, $this->c->reservations()->allNights());
        $found = false;
        foreach ($this->c->auditLogs()->all() as $log) {
            $found = $found || ($log->entityId === $staleId && $log->oldValue === 'beklemede' && $log->newValue === 'suresi_doldu');
        }
        self::assertTrue($found, 'Süre dolumu denetim kaydına yazıldı');
    }

    #[Group('VT-08')]
    #[Group('VT-01')]
    #[Group('NFR-13')]
    public function testSessionUsesReadCommittedAndFiveSecondLockWaitTimeout(): void
    {
        $db = $this->c->mysqlDatabase();
        $row = $db->one('SELECT @@session.transaction_isolation AS iso, @@session.innodb_lock_wait_timeout AS t');
        self::assertNotNull($row);
        self::assertSame('READ-COMMITTED', $row['iso']);
        self::assertSame(5, (int) $row['t']);

        // READ COMMITTED davranışı: açık işlem, başka bağlantının COMMIT ettiği satırı görür.
        $reader = $this->secondConnection();
        $reader->pdo()->beginTransaction();
        try {
            $before = (int) ($reader->one('SELECT COUNT(*) AS n FROM bookable_units')['n'] ?? -1);
            $this->unit($this->unit->propertyId, 1000, 2, '103'); // ilk bağlantı, autocommit
            $after = (int) ($reader->one('SELECT COUNT(*) AS n FROM bookable_units')['n'] ?? -1);
        } finally {
            $reader->pdo()->rollBack();
        }
        self::assertSame($before + 1, $after, 'Tekrarlanamayan okuma: READ COMMITTED');
    }

    // ------------------------------------------------------------------ yardımcılar

    /** Eski nesneyle (başka işlem durumu değiştirdikten sonra) Onaylandı geçişi dener. */
    private function transitionStale(Container $c, ?Reservation $stale): bool
    {
        self::assertNotNull($stale);
        $c->stateMachine()->transition($stale, ReservationStatus::Onaylandi, null, 'Eski görünümle onay');

        return true;
    }

    private function secondConnection(int $lockWaitSeconds = 5, int $retries = 2): MySqlDatabase
    {
        $s = $this->c->settings;

        return new MySqlDatabase($s->dbHost, $s->dbPort, $s->dbName, $s->dbUser, $s->dbPassword, $lockWaitSeconds, $retries);
    }

    private function saveReservation(string $number, string $key, ?DateTimeImmutable $expiresAt = null): Reservation
    {
        return $this->c->tx()->transactional(fn () => $this->c->reservations()->createWithNights(
            $this->reservation($number, $key, $expiresAt),
            [],
            [$this->d('2026-11-10')],
        ));
    }

    private function reservation(string $number, string $key, ?DateTimeImmutable $expiresAt = null): Reservation
    {
        $now = $this->clock->now();

        return new Reservation(
            null,
            $number,
            $this->customerId,
            (int) $this->unit->id,
            $this->d('2026-11-10'),
            $this->d('2026-11-11'),
            1,
            ReservationStatus::Beklemede,
            $expiresAt ?? $now->modify('+10 minutes'),
            100000,
            CancellationPolicy::Orta,
            $key,
            'Test',
            '0532 000 00 00',
            null,
            null,
            null,
            0,
            $now,
            $now,
        );
    }
}
