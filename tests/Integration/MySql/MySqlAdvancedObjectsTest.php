<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Model\BookableUnit;
use App\Model\ModerationStatus;
use App\Model\Reservation;
use App\Model\Review;
use App\Model\Role;
use App\Repository\MySql\MySqlDatabase;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;

/**
 * 005_gelismis.sql nesneleri (docs/veritabani.md "Gelişmiş SQL nesneleri"): görünümler, saklı yordam,
 * tetikleyiciler ve günlük temizlik olayı. Yalnızca MySQL kipinde koşar (EVOTEL_TEST_STORAGE=mysql).
 */
#[Group('mysql')]
#[Group('NFR-20')]
final class MySqlAdvancedObjectsTest extends AppTestCase
{
    private const SIGNAL_ERROR = 1644; // SIGNAL SQLSTATE '45000' (kullanıcı tanımlı hata)

    protected function setUp(): void
    {
        parent::setUp();
        if (!$this->usesMySql()) {
            self::markTestSkipped('MySQL testleri için: composer test:mysql (EVOTEL_TEST_STORAGE=mysql).');
        }
    }

    // ---------------------------------------------------------------- görünümler

    #[Group('VT-02')]
    #[Group('VT-03')]
    public function testViewsExistAndAreNotCountedAsTables(): void
    {
        $views = array_column($this->db()->select(
            "SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW' ORDER BY TABLE_NAME"
        ), 't');
        self::assertSame(['v_ilan_ozet', 'v_odeme_ozet', 'v_rezervasyon_detay'], $views);
        $tables = $this->db()->one(
            "SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        );
        self::assertSame(21, (int) ($tables['n'] ?? 0), '20 ER tablosu + schema_migrations; görünümler tablo sayılmaz');
    }

    #[Group('VT-02')]
    #[Group('VT-05')]
    #[Group('FR-30')]
    public function testReservationDetailViewJoinsUnitPropertyAndCustomer(): void
    {
        [$res, $unit] = $this->scenario();
        $row = $this->db()->one('SELECT * FROM v_rezervasyon_detay WHERE reservation_no = ?', [$res['paid']->number]);
        self::assertNotNull($row);
        self::assertSame((int) $res['paid']->id, (int) $row['reservation_id']);
        self::assertSame(2, (int) $row['nights']);
        self::assertSame('Trabzon', $row['city']);
        self::assertSame((int) $unit->id, (int) $row['unit_id']);
        self::assertSame('Test Musteri', $row['customer_name']);
        self::assertSame('onaylandi', $row['status']);
        self::assertSame(
            (int) $this->db()->one('SELECT COUNT(*) AS n FROM reservations')['n'],
            (int) $this->db()->one('SELECT COUNT(*) AS n FROM v_rezervasyon_detay')['n'],
            'Her rezervasyon görünümde tam bir kez yer alır'
        );
    }

    #[Group('VT-05')]
    #[Group('BR-30')]
    public function testPaymentSummaryViewCountsOnlyCapturedPayments(): void
    {
        [$res] = $this->scenario();
        $paid = $this->db()->one('SELECT * FROM v_odeme_ozet WHERE reservation_id = ?', [(int) $res['paid']->id]);
        self::assertNotNull($paid);
        self::assertSame(1, (int) $paid['payment_count']);
        self::assertSame((int) $res['paid']->totalPrice, $this->kurus($paid['paid_amount']));
        self::assertSame(0, $this->kurus($paid['refunded_amount']));
        self::assertSame((int) $res['paid']->totalPrice, $this->kurus($paid['net_amount']));

        $hold = $this->db()->one('SELECT * FROM v_odeme_ozet WHERE reservation_id = ?', [(int) $res['hold']->id]);
        self::assertNotNull($hold);
        self::assertSame(0, (int) $hold['payment_count']);
        self::assertSame(0, $this->kurus($hold['paid_amount']), 'Ödemesiz rezervasyon 0 görünür (LEFT JOIN)');

        $cancelled = $this->db()->one('SELECT * FROM v_odeme_ozet WHERE reservation_id = ?', [(int) $res['cancelled']->id]);
        self::assertNotNull($cancelled);
        self::assertGreaterThan(0, $this->kurus($cancelled['refunded_amount']), 'İptalde iade görünür');
        self::assertSame(
            $this->kurus($cancelled['paid_amount']) - $this->kurus($cancelled['refunded_amount']),
            $this->kurus($cancelled['net_amount'])
        );
    }

    #[Group('VT-05')]
    #[Group('BR-30')]
    public function testPropertySummaryViewCountsUnitsReservationsReviewsAndRevenue(): void
    {
        [$res, , $propertyId] = $this->scenario();
        $this->addReview((int) $res['paid']->id, 5, ModerationStatus::Yayinda);
        $this->addReview((int) $res['cancelled']->id, 1, ModerationStatus::Gizlendi);

        $row = $this->db()->one('SELECT * FROM v_ilan_ozet WHERE property_id = ?', [$propertyId]);
        self::assertNotNull($row);
        self::assertSame(1, (int) $row['unit_count']);
        self::assertSame(3, (int) $row['reservation_count'], 'Tüm durumlardaki rezervasyonlar sayılır');
        self::assertSame(1, (int) $row['review_count'], 'Yalnızca yayındaki yorumlar sayılır');
        self::assertSame('5.00', (string) $row['avg_rating']);
        $expected = $this->kurus($this->db()->one(
            "SELECT SUM(p.amount - p.refund_amount) AS s FROM payments p
             JOIN reservations r ON r.id = p.reservation_id JOIN bookable_units u ON u.id = r.unit_id
             WHERE u.property_id = ? AND p.status IN ('basarili', 'kismen_iade', 'iade_edildi')",
            [$propertyId]
        )['s']);
        self::assertSame($expected, $this->kurus($row['total_revenue']));
        self::assertGreaterThan(0, $expected);
    }

    #[Group('VT-05')]
    public function testPropertySummaryViewKeepsPropertyWithoutUnitsOrReservations(): void
    {
        $host = $this->user(Role::IlanSahibi);
        $property = $this->property((int) $host->id);
        $row = $this->db()->one('SELECT * FROM v_ilan_ozet WHERE property_id = ?', [(int) $property->id]);
        self::assertNotNull($row);
        self::assertSame(0, (int) $row['unit_count']);
        self::assertSame(0, (int) $row['reservation_count']);
        self::assertSame(0, $this->kurus($row['total_revenue']));
        self::assertNull($row['avg_rating']);
    }

    // ---------------------------------------------------------------- saklı yordam

    #[Group('VT-05')]
    #[Group('FR-30')]
    #[Group('BR-30')]
    public function testReportProcedureMatchesRepositoryReportRows(): void
    {
        [, , $propertyId] = $this->scenario();
        $ownerId = (int) $this->db()->one('SELECT owner_id FROM properties WHERE id = ?', [$propertyId])['owner_id'];
        foreach ([null, $ownerId] as $owner) {
            $sets = $this->callProcedure('2026-11-01', '2026-12-01', $owner);
            self::assertCount(2, $sets);
            $expected = [];
            foreach ($this->c->reservations()->reportRows($owner, $this->range('2026-11-01', '2026-12-01')) as $row) {
                $expected[$row->reservationId] = [
                    $row->status->value, $row->checkIn->format('Y-m-d'), $row->checkOut->format('Y-m-d'), $row->paid, $row->refunded,
                ];
            }
            $actual = [];
            foreach ($sets[0] as $row) {
                $actual[(int) $row['id']] = [
                    (string) $row['status'], (string) $row['check_in'], (string) $row['check_out'],
                    $this->kurus($row['odenen']), $this->kurus($row['iade']),
                ];
            }
            self::assertNotSame([], $expected);
            self::assertSame($expected, $actual, 'CALL sonucu = ReservationRepositoryInterface::reportRows()');
        }
    }

    #[Group('VT-05')]
    #[Group('BR-30')]
    public function testReportProcedureEqualsSqlFileQueries(): void
    {
        [, , $propertyId] = $this->scenario();
        $ownerId = (int) $this->db()->one('SELECT owner_id FROM properties WHERE id = ?', [$propertyId])['owner_id'];
        $file = (string) file_get_contents(dirname(__DIR__, 3) . '/database/sorgular/doluluk-gelir-raporu.sql');
        foreach ([null, $ownerId] as $owner) {
            $sql = preg_replace(
                '/^SET @baslangic = .*;$/m',
                "SET @baslangic = '2026-11-01', @bitis_haric = '2026-12-01', @ilan_sahibi = " . ($owner ?? 'NULL') . ';',
                $file,
                -1,
                $count
            );
            self::assertSame(1, $count);
            $fromFile = $this->resultSets((string) $sql);
            self::assertCount(2, $fromFile);
            self::assertSame($fromFile, $this->callProcedure('2026-11-01', '2026-12-01', $owner));
        }
        $second = $this->callProcedure('2026-11-01', '2026-12-01', null)[1];
        self::assertGreaterThan(0, array_sum(array_map(static fn (array $r): int => (int) $r['dolu_gece'], $second)));
    }

    #[Group('VT-05')]
    public function testReportProcedureRejectsInvalidPeriod(): void
    {
        $this->assertSignal(fn () => $this->callProcedure('2026-12-01', '2026-12-01', null));
        $this->assertSignal(fn () => $this->callProcedure('2026-12-02', '2026-12-01', null));
    }

    // ---------------------------------------------------------------- tetikleyiciler

    #[Group('VT-02')]
    #[Group('FR-15')]
    #[Group('BR-12')]
    #[Group('NFR-20')]
    public function testReservationStatusTriggerRejectsLeavingFinalStates(): void
    {
        [$res, $unit] = $this->scenario();
        $id = (int) $res['cancelled']->id; // iptal_edildi: son durum
        foreach (['beklemede', 'onaylandi', 'tamamlandi', 'reddedildi', 'suresi_doldu'] as $to) {
            $this->assertSignal(fn () => $this->db()->execute('UPDATE reservations SET status = ? WHERE id = ?', [$to, $id]));
        }
        self::assertSame('iptal_edildi', $this->db()->one('SELECT status FROM reservations WHERE id = ?', [$id])['status']);

        // Diğer son durumlar: kayıtlar doğrudan INSERT ile bu durumda oluşturulur (INSERT tetikleyicisi yoktur).
        $day = 1;
        foreach (['reddedildi', 'suresi_doldu', 'tamamlandi'] as $final) {
            $rid = $this->insertReservation($final, (int) $unit->id, 'RZ-T-' . $day, '2027-01-0' . $day, '2027-01-0' . ($day + 1));
            $day += 2;
            foreach (['beklemede', 'onaylandi', 'iptal_edildi', 'reddedildi', 'suresi_doldu', 'tamamlandi'] as $to) {
                if ($to === $final) {
                    self::assertSame(0, $this->db()->execute('UPDATE reservations SET status = ? WHERE id = ?', [$to, $rid]), 'aynı duruma güncelleme hata vermez');
                    continue;
                }
                $this->assertSignal(fn () => $this->db()->execute('UPDATE reservations SET status = ? WHERE id = ?', [$to, $rid]));
            }
            self::assertSame($final, $this->db()->one('SELECT status FROM reservations WHERE id = ?', [$rid])['status']);
        }
    }

    #[Group('VT-02')]
    #[Group('FR-15')]
    #[Group('BR-12')]
    #[Group('NFR-20')]
    public function testReservationStatusTriggerRejectsTransitionsMissingFromTable(): void
    {
        [$res] = $this->scenario();
        $paid = (int) $res['paid']->id; // onaylandi
        foreach (['beklemede', 'reddedildi', 'suresi_doldu'] as $to) {
            $this->assertSignal(fn () => $this->db()->execute('UPDATE reservations SET status = ? WHERE id = ?', [$to, $paid]));
        }
        // izinli geçişler ve durumu değiştirmeyen güncelleme serbest
        self::assertSame(1, $this->db()->execute('UPDATE reservations SET updated_at = NOW() WHERE id = ?', [$paid]));
        self::assertSame(1, $this->db()->execute('UPDATE reservations SET status = ? WHERE id = ?', ['tamamlandi', $paid]));
        $hold = (int) $res['hold']->id; // beklemede
        self::assertSame(1, $this->db()->execute('UPDATE reservations SET status = ? WHERE id = ?', ['onaylandi', $hold]));
        self::assertSame(1, $this->db()->execute('UPDATE reservations SET status = ? WHERE id = ?', ['iptal_edildi', $hold]));
    }

    #[Group('VT-02')]
    #[Group('BR-16')]
    public function testReservationPriceTriggerRejectsTotalPriceChange(): void
    {
        [$res] = $this->scenario();
        $id = (int) $res['hold']->id;
        $before = $this->db()->one('SELECT total_price FROM reservations WHERE id = ?', [$id])['total_price'];
        $this->assertSignal(fn () => $this->db()->execute('UPDATE reservations SET total_price = total_price + 1 WHERE id = ?', [$id]));
        self::assertSame($before, $this->db()->one('SELECT total_price FROM reservations WHERE id = ?', [$id])['total_price']);
        // aynı değerle güncelleme ve diğer sütunlar serbest
        self::assertSame(1, $this->db()->execute('UPDATE reservations SET total_price = ?, note = ? WHERE id = ?', [$before, 'not', $id]));
    }

    #[Group('VT-02')]
    public function testPropertyDeleteTriggerBlocksPhysicalDeleteButNotMaintenance(): void
    {
        $host = $this->user(Role::IlanSahibi);
        $property = $this->property((int) $host->id);
        $id = (int) $property->id;
        $this->assertSignal(fn () => $this->db()->execute('DELETE FROM properties WHERE id = ?', [$id]));
        self::assertSame(1, (int) $this->db()->one('SELECT COUNT(*) AS n FROM properties WHERE id = ?', [$id])['n']);

        // bakım (boşaltma, yedek geri yükleme, içe aktarma) FOREIGN_KEY_CHECKS = 0 ile çalışır
        $this->db()->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            self::assertSame(1, $this->db()->execute('DELETE FROM properties WHERE id = ?', [$id]));
        } finally {
            $this->db()->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        // resetStorage()/truncateAll() de tetikleyiciye takılmaz
        $this->property((int) $host->id);
        $this->c->migrator()->truncateAll();
        self::assertSame(0, (int) $this->db()->one('SELECT COUNT(*) AS n FROM properties')['n']);
    }

    #[Group('VT-02')]
    public function testPaymentRefundRangeIsGuardedByCheckConstraintNotTrigger(): void
    {
        $triggers = array_column($this->db()->select(
            'SELECT TRIGGER_NAME AS t FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ?',
            ['payments']
        ), 't');
        self::assertSame([], $triggers, 'payments için tetikleyici yok: ck_payments_money CHECK kısıtı yeterli');
        $check = $this->db()->one(
            "SELECT CHECK_CLAUSE AS c FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'ck_payments_money'"
        );
        self::assertNotNull($check);
    }

    #[Group('VT-02')]
    public function testTriggersAreRegisteredWithExpectedTimings(): void
    {
        $rows = $this->db()->select(
            'SELECT TRIGGER_NAME AS t, ACTION_TIMING AS timing, EVENT_MANIPULATION AS ev, EVENT_OBJECT_TABLE AS tbl
             FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY TRIGGER_NAME'
        );
        $found = array_map(static fn (array $r): string => $r['t'] . ':' . $r['timing'] . ' ' . $r['ev'] . ' ' . $r['tbl'], $rows);
        self::assertSame([
            'trg_properties_bd_silme:BEFORE DELETE properties',
            'trg_reservations_bu_durum:BEFORE UPDATE reservations',
            'trg_reservations_bu_fiyat:BEFORE UPDATE reservations',
        ], $found);
    }

    // ---------------------------------------------------------------- olay

    #[Group('VT-02')]
    public function testCleanupEventIsDefinedDaily(): void
    {
        $event = $this->db()->one(
            'SELECT STATUS AS s, INTERVAL_VALUE AS v, INTERVAL_FIELD AS f, EVENT_TYPE AS t, EVENT_DEFINITION AS d
             FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = ?',
            ['ev_temizlik']
        );
        self::assertNotNull($event);
        self::assertSame('RECURRING', $event['t']);
        self::assertSame(['1', 'DAY'], [(string) $event['v'], (string) $event['f']]);
        // Test veritabanında AppTestCase olayı kapatır (gerçek NOW() ile FrozenClock verisini silmesin); ENABLED durumu
        // migration-taze veritabanında MySqlSchemaErTest::testCleanupEventIsEnabledInFreshSqlFileDatabase ile doğrulanır.
        self::assertSame('DISABLED', $event['s']);
        self::assertStringNotContainsString('reservations', (string) $event['d'], 'Olay rezervasyon durumlarına dokunmaz');
    }

    #[Group('VT-02')]
    public function testCleanupEventBodyDeletesOnlyStaleRows(): void
    {
        $user = (int) $this->user()->id;
        $db = $this->db();
        $tokens = [
            'suresi-gecmis' => ['NOW() - INTERVAL 1 HOUR', 'NULL', false],
            'kullanilmis' => ['NOW() + INTERVAL 1 HOUR', 'NOW()', false],
            'gecerli' => ['NOW() + INTERVAL 1 HOUR', 'NULL', true],
        ];
        foreach ($tokens as $hash => [$expires, $used]) {
            $db->exec(sprintf(
                "INSERT INTO password_reset_tokens (user_id, token_hash, expires_at, used_at) VALUES (%d, '%s', %s, %s)",
                $user,
                $hash,
                $expires,
                $used
            ));
        }
        $attempts = [
            'eski-kilit@test.local' => 'NOW() - INTERVAL 2 DAY',
            'yeni-kilit@test.local' => 'NOW() - INTERVAL 1 HOUR',
            'acik-kilit@test.local' => 'NOW() + INTERVAL 10 MINUTE',
            'kilitsiz@test.local' => 'NULL',
        ];
        foreach ($attempts as $email => $locked) {
            $db->exec(sprintf(
                "INSERT INTO login_attempts (email, failed_count, last_failed_at, locked_until) VALUES ('%s', 3, NOW() - INTERVAL 3 DAY, %s)",
                $email,
                $locked
            ));
        }

        $this->runEventBody();

        self::assertSame(['gecerli'], array_column($db->select('SELECT token_hash FROM password_reset_tokens'), 'token_hash'));
        $left = array_column($db->select('SELECT email FROM login_attempts ORDER BY email'), 'email');
        self::assertSame(['acik-kilit@test.local', 'kilitsiz@test.local', 'yeni-kilit@test.local'], $left);
    }

    #[Group('VT-02')]
    public function testCleanupEventDoesNotTouchReservations(): void
    {
        [$res] = $this->scenario();
        $before = $this->db()->select('SELECT id, status, updated_at FROM reservations ORDER BY id');
        $this->runEventBody();
        self::assertSame($before, $this->db()->select('SELECT id, status, updated_at FROM reservations ORDER BY id'));
        self::assertNotEmpty($res);
    }

    // ---------------------------------------------------------------- Migrator

    #[Group('VT-03')]
    public function testFreshDropsAndRecreatesAllObjects(): void
    {
        $migrator = $this->c->migrator();
        $done = $migrator->fresh();
        self::disableCleanupEvent($this->c);
        self::assertContains('005_gelismis.sql', $done);
        self::assertSame([], $migrator->migrate(), 'İkinci çalıştırma hiçbir şey yapmaz');
        $routines = $this->db()->one(
            "SELECT COUNT(*) AS n FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_doluluk_gelir_raporu'"
        );
        self::assertSame(1, (int) ($routines['n'] ?? 0));
    }

    // ---------------------------------------------------------------- yardımcılar

    /**
     * 2 ilan (2 sahip), müşteri, onaylı+ödemeli, bekleyen, iptal+iadeli ve dönemi aşan bir rezervasyon.
     *
     * @return array{0: array<string, Reservation>, 1: BookableUnit, 2: int}
     */
    private function scenario(): array
    {
        $host1 = $this->user(Role::IlanSahibi);
        $host2 = $this->user(Role::IlanSahibi);
        $customer = $this->user(Role::Musteri);
        $this->db()->execute("UPDATE users SET first_name = 'Test', last_name = 'Musteri' WHERE id = ?", [(int) $customer->id]);
        $property1 = $this->property((int) $host1->id);
        $property2 = $this->property((int) $host2->id);
        $unit1 = $this->unit((int) $property1->id);
        $unit2 = $this->unit((int) $property2->id);
        $cid = (int) $customer->id;

        $paid = $this->bookAndPay($cid, $unit1, '2026-11-10', '2026-11-12');
        $hold = $this->book($cid, $unit1, '2026-11-20', '2026-11-22');
        $cancelled = $this->bookAndPay($cid, $unit1, '2026-11-15', '2026-11-17');
        $this->c->reservationService()->cancelByCustomer($cancelled->number, $cid, 'Plan değişti');
        $cancelled = $this->c->reservations()->findById((int) $cancelled->id) ?? $cancelled;
        $this->bookAndPay($cid, $unit2, '2026-11-28', '2026-12-03');

        return [['paid' => $paid, 'hold' => $hold, 'cancelled' => $cancelled], $unit1, (int) $property1->id];
    }

    private function addReview(int $reservationId, int $rating, ModerationStatus $status): void
    {
        $customerId = (int) $this->db()->one('SELECT customer_id FROM reservations WHERE id = ?', [$reservationId])['customer_id'];
        $this->c->reviews()->save(new Review(null, $reservationId, $customerId, $rating, 'Yorum', $status, $this->clock->now()));
    }

    /** DECIMAL metnini ("1080.00") kuruşa çevirir. */
    private function kurus(mixed $decimal): int
    {
        return (int) round(((float) $decimal) * 100);
    }

    private function db(): MySqlDatabase
    {
        return $this->c->mysqlDatabase();
    }

    private function insertReservation(string $status, int $unitId, string $no, string $in, string $out): int
    {
        $customerId = (int) $this->user()->id;
        $this->db()->execute(
            "INSERT INTO reservations (reservation_no, customer_id, unit_id, check_in, check_out, guest_count, status, total_price, cancellation_policy,
                 idempotency_key, contact_name, contact_phone, refund_amount, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, 100.00, 'orta', ?, 'Test', '0532 000 00 00', 0.00, NOW(), NOW())",
            [$no, $customerId, $unitId, $in, $out, $status, 'key-' . $no]
        );

        return (int) $this->db()->one('SELECT id FROM reservations WHERE reservation_no = ?', [$no])['id'];
    }

    private function assertSignal(callable $action): void
    {
        try {
            $action();
        } catch (PDOException $e) {
            self::assertSame(self::SIGNAL_ERROR, (int) ($e->errorInfo[1] ?? 0), 'SIGNAL 45000 beklenirdi: ' . $e->getMessage());

            return;
        }
        self::fail('Tetikleyici/yordam SIGNAL 45000 ile reddetmeliydi');
    }

    /** Olay gövdesindeki DELETE komutlarını, olay zamanlayıcısını beklemeden elle çalıştırır. */
    private function runEventBody(): void
    {
        $definition = (string) $this->db()->one(
            'SELECT EVENT_DEFINITION AS d FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = ?',
            ['ev_temizlik']
        )['d'];
        $body = preg_replace('/^\s*BEGIN\s*|\s*END\s*$/i', '', $definition) ?? '';
        $ran = 0;
        foreach (explode(';', $body) as $statement) {
            if (trim($statement) !== '') {
                self::assertStringStartsWith('DELETE FROM', ltrim($statement), 'Olay yalnızca DELETE içerir');
                $this->db()->exec($statement);
                $ran++;
            }
        }
        self::assertSame(2, $ran);
    }

    /** @return list<list<array<string, mixed>>> */
    private function callProcedure(string $from, string $toExclusive, ?int $owner): array
    {
        return $this->resultSets(sprintf("CALL sp_doluluk_gelir_raporu('%s', '%s', %s)", $from, $toExclusive, $owner === null ? 'NULL' : (string) $owner));
    }

    /** @return list<list<array<string, mixed>>> sonuç kümeleri (SET gibi sütunsuz ifadeler atlanır) */
    private function resultSets(string $sql): array
    {
        $s = $this->c->settings;
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $s->dbHost, $s->dbPort, $s->dbName),
            $s->dbUser,
            $s->dbPassword,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $statement = $pdo->query($sql);
        $sets = [];
        if ($statement !== false) {
            do {
                if ($statement->columnCount() > 0) {
                    $sets[] = $statement->fetchAll();
                }
            } while ($statement->nextRowset());
        }

        return $sets;
    }
}
