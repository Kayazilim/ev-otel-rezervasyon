<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Model\BookableUnit;
use App\Model\Reservation;
use App\Model\Role;
use App\Repository\MySql\MySqlDatabase;
use App\Repository\MySql\Migrator;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AppTestCase;

/**
 * Veritabanı şemasının ER diyagramına (docs/tasarim.md Bölüm 3) uyumu, kısıtlar ve SQL teslim dosyaları.
 * Yalnızca MySQL modunda koşar: EVOTEL_TEST_STORAGE=mysql (composer test:mysql).
 */
#[Group('mysql')]
final class MySqlSchemaErTest extends AppTestCase
{
    private const SQL_FILE_DB = 'evotel_sqldosya_test';

    private static bool $sqlFilesImported = false;

    /** @var array<string, array<string, array{type: string, keys: list<string>, note: string}>>|null */
    private static ?array $er = null;

    private int $customerId;
    private BookableUnit $unit;
    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();
        if (!$this->usesMySql()) {
            self::markTestSkipped('MySQL testleri için: composer test:mysql (EVOTEL_TEST_STORAGE=mysql).');
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$sqlFilesImported) {
            self::serverPdo()->exec('DROP DATABASE IF EXISTS `' . self::SQL_FILE_DB . '`');
            self::$sqlFilesImported = false;
        }
    }

    // ---------------------------------------------------------------- ER uyumu

    #[Group('VT-02')]
    #[Group('NFR-05')]
    public function testErDiagramTablesAndColumnsExistInDatabase(): void
    {
        $er = self::parseEr();
        self::assertCount(20, $er, 'ER diyagramında 20 varlık olmalı');

        $dbTables = array_column($this->db()->select(
            "SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        ), 't');
        $problems = [];
        foreach (array_diff(array_keys($er), $dbTables) as $table) {
            $problems[] = $table . ': ER\'de var, veritabanında yok';
        }
        foreach (array_diff($dbTables, array_keys($er), ['schema_migrations']) as $table) {
            $problems[] = $table . ': veritabanında var, ER\'de yok';
        }

        $columns = $this->dbColumns();
        foreach ($er as $table => $erColumns) {
            foreach (array_diff(array_keys($erColumns), array_keys($columns[$table] ?? [])) as $column) {
                $problems[] = $table . '.' . $column . ': ER\'de var, veritabanında yok';
            }
            foreach (array_diff(array_keys($columns[$table] ?? []), array_keys($erColumns)) as $column) {
                $problems[] = $table . '.' . $column . ': veritabanında var, ER\'de yok';
            }
        }
        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Group('VT-02')]
    public function testErColumnTypesAndNullabilityMatchDatabase(): void
    {
        $map = [
            // ER'deki genel tipler fiziksel tipleri kapsar: int -> (tiny|small|medium|big)int, string -> varchar/char/text (uzun metin sütunları)
            'int' => ['int', 'bigint', 'smallint', 'mediumint', 'tinyint'],
            'string' => ['varchar', 'char', 'text'],
            'text' => ['text', 'mediumtext', 'longtext'],
            'datetime' => ['datetime', 'timestamp'],
            'date' => ['date'],
            'decimal' => ['decimal'],
            'tinyint' => ['tinyint'],
            'boolean' => ['tinyint'],
            'enum' => ['enum'],
        ];
        $columns = $this->dbColumns();
        $problems = [];
        foreach (self::parseEr() as $table => $erColumns) {
            foreach ($erColumns as $name => $def) {
                $db = $columns[$table][$name] ?? null;
                if ($db === null) {
                    continue; // varlık/sütun eksikliği başka testte raporlanır
                }
                if (!isset($map[$def['type']])) {
                    $problems[] = $table . '.' . $name . ': ER tipi tanınmıyor (' . $def['type'] . ')';
                } elseif (!in_array($db['data_type'], $map[$def['type']], true)) {
                    $problems[] = sprintf('%s.%s: ER tipi %s, veritabanı %s', $table, $name, $def['type'], $db['data_type']);
                }
                if (
                    $def['type'] === 'decimal' && preg_match('/DECIMAL\((\d+),(\d+)\)/i', $def['note'], $m) === 1
                    && ((int) $db['precision'] !== (int) $m[1] || (int) $db['scale'] !== (int) $m[2])
                ) {
                    $problems[] = sprintf('%s.%s: ER DECIMAL(%s,%s), veritabanı DECIMAL(%s,%s)', $table, $name, $m[1], $m[2], $db['precision'], $db['scale']);
                }
                if (stripos($def['note'], 'NULL olabilir') !== false && $db['nullable'] !== 'YES') {
                    $problems[] = $table . '.' . $name . ': ER "NULL olabilir" diyor, sütun NOT NULL';
                }
                if (in_array('PK', $def['keys'], true) && $db['nullable'] === 'YES') {
                    $problems[] = $table . '.' . $name . ': PK sütunu NULL olabilir';
                }
            }
        }
        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Group('VT-02')]
    #[Group('NFR-05')]
    public function testErPrimaryKeysMatchDatabase(): void
    {
        $dbPk = [];
        $rows = $this->db()->select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY TABLE_NAME, ORDINAL_POSITION"
        );
        foreach ($rows as $row) {
            $dbPk[(string) $row['t']][] = (string) $row['c'];
        }
        $problems = [];
        foreach (self::parseEr() as $table => $erColumns) {
            $expected = array_keys(array_filter($erColumns, static fn (array $d): bool => in_array('PK', $d['keys'], true)));
            $actual = $dbPk[$table] ?? [];
            sort($expected);
            sort($actual);
            if ($expected !== $actual) {
                $problems[] = sprintf('%s: ER PK (%s), veritabanı PK (%s)', $table, implode(', ', $expected), implode(', ', $actual));
            }
        }
        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Group('VT-02')]
    #[Group('NFR-05')]
    public function testErForeignKeyColumnsHaveRealForeignKeys(): void
    {
        $fkColumns = [];
        foreach (
            $this->db()->select(
                'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL'
            ) as $row
        ) {
            $fkColumns[$row['t'] . '.' . $row['c']] = (string) $row['rt'];
        }
        $er = self::parseEr();
        $problems = [];
        $marked = [];
        foreach ($er as $table => $erColumns) {
            foreach ($erColumns as $name => $def) {
                if (!in_array('FK', $def['keys'], true)) {
                    continue;
                }
                $marked[$table . '.' . $name] = true;
                if (!isset($fkColumns[$table . '.' . $name])) {
                    $problems[] = $table . '.' . $name . ': ER\'de FK, veritabanında FOREIGN KEY yok';
                } elseif (!isset($er[$fkColumns[$table . '.' . $name]])) {
                    $problems[] = $table . '.' . $name . ': FK ER dışı tabloya gidiyor (' . $fkColumns[$table . '.' . $name] . ')';
                }
            }
        }
        foreach (array_keys($fkColumns) as $key) {
            if (!isset($marked[$key])) {
                $problems[] = $key . ': veritabanında FOREIGN KEY, ER\'de FK işareti yok';
            }
        }
        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Group('VT-02')]
    public function testErUniqueKeysAndCompositeUniquesHaveUniqueIndexes(): void
    {
        $unique = [];
        foreach (
            $this->db()->select(
                'SELECT TABLE_NAME AS t, INDEX_NAME AS i, COLUMN_NAME AS c FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0 ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX'
            ) as $row
        ) {
            $unique[$row['t']][$row['i']][] = (string) $row['c'];
        }
        $has = static function (string $table, array $cols) use ($unique): bool {
            foreach ($unique[$table] ?? [] as $indexCols) {
                if ($indexCols === $cols) {
                    return true;
                }
            }

            return false;
        };

        $problems = [];
        $checked = 0;
        foreach (self::parseEr() as $table => $erColumns) {
            foreach ($erColumns as $name => $def) {
                $required = [];
                if (in_array('UK', $def['keys'], true)) {
                    $required[] = [$name];
                }
                if (preg_match('/UK \(([^)]+)\)/', $def['note'], $m) === 1) {
                    $required[] = array_map('trim', explode(',', $m[1]));
                }
                foreach ($required as $cols) {
                    $checked++;
                    if (!$has($table, $cols)) {
                        $problems[] = sprintf('%s.%s: UNIQUE indeks (%s) yok', $table, $name, implode(', ', $cols));
                    }
                }
            }
        }
        self::assertGreaterThan(10, $checked, 'ER\'den en az 10 UK beklenir');
        self::assertTrue($has('reservation_nights', ['unit_id', 'night_date']), 'UNIQUE(unit_id, night_date) çift rezervasyonun son savunması');
        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Group('VT-02')]
    public function testErEnumValuesMatchDatabaseEnums(): void
    {
        $columns = $this->dbColumns();
        $problems = [];
        $checked = 0;
        foreach (self::parseEr() as $table => $erColumns) {
            foreach ($erColumns as $name => $def) {
                if ($def['type'] !== 'enum' || preg_match('/^[a-z_]+(, [a-z_]+)*$/', $def['note']) !== 1) {
                    continue; // "anlık görüntü (BR-29)" gibi açıklama notları değer listesi değildir
                }
                $checked++;
                $expected = explode(', ', $def['note']);
                $actual = $columns[$table][$name]['enum'] ?? [];
                if ($expected !== $actual) {
                    $problems[] = sprintf('%s.%s: ER ENUM(%s), veritabanı ENUM(%s)', $table, $name, implode(',', $expected), implode(',', $actual));
                }
            }
        }
        self::assertGreaterThanOrEqual(15, $checked, 'ER\'de en az 15 ENUM listesi beklenir');
        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Group('VT-02')]
    public function testErParserReadsKnownDefinitions(): void
    {
        $er = self::parseEr();
        self::assertSame(['PK', 'FK'], $er['property_amenities']['property_id']['keys']);
        self::assertSame(['FK', 'UK'], $er['reviews']['reservation_id']['keys']);
        self::assertSame('UK (unit_id, night_date)', $er['reservation_nights']['unit_id']['note']);
        self::assertSame('enum', $er['users']['role']['type']);
        self::assertSame('musteri, ilan_sahibi, yonetici', $er['users']['role']['note']);
    }

    // ---------------------------------------------------------------- VT-01

    #[Group('VT-01')]
    public function testAllTablesAreInnoDbUtf8mb4AndConnectionIsUtf8mb4(): void
    {
        $rows = $this->db()->select(
            "SELECT TABLE_NAME AS t, ENGINE AS e, TABLE_COLLATION AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        );
        self::assertGreaterThanOrEqual(21, count($rows), '20 uygulama tablosu + schema_migrations');
        foreach ($rows as $row) {
            self::assertSame('InnoDB', $row['e'], $row['t'] . ' InnoDB olmalı (transaction + satır kilidi)');
            self::assertStringStartsWith('utf8mb4_', (string) $row['c'], $row['t'] . ' utf8mb4 olmalı');
        }

        $conn = $this->db()->one('SELECT @@character_set_client AS cl, @@character_set_connection AS cn, @@character_set_results AS re');
        self::assertSame(['utf8mb4', 'utf8mb4', 'utf8mb4'], array_values((array) $conn));
        $dbCharset = $this->db()->one('SELECT DEFAULT_CHARACTER_SET_NAME AS cs FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
        self::assertSame('utf8mb4', $dbCharset['cs'] ?? null);
        self::assertSame('Türkçe İĞÜŞÖÇ ışğüöç', $this->db()->one('SELECT ? AS s', ['Türkçe İĞÜŞÖÇ ışğüöç'])['s'] ?? null, 'Türkçe karakterler bozulmadan gidip gelir');
    }

    // ---------------------------------------------------------------- VT-02 kısıtlar

    #[Group('VT-02')]
    #[Group('NFR-05')]
    public function testOrphanForeignKeyIsRejectedWith1452(): void
    {
        $this->seedBase();
        $this->assertSqlError(1452, fn () => $this->insertProperty(999999));
        $this->assertSqlError(1452, fn () => $this->insertReservation('RZ-X1', 'k-x1', '2026-12-01', '2026-12-03', 999999));
    }

    #[Group('VT-02')]
    #[Group('FR-01')]
    public function testDuplicateUserEmailIsRejectedWith1062(): void
    {
        $existing = $this->user(Role::Musteri, 'tekil@test.local');
        // Sarmalayıcı (MySqlDatabase) 1062'yi UniqueConstraintException'a çevirdiği için ham PDO kullanılır.
        $this->assertSqlError(1062, function () use ($existing): void {
            $this->db()->pdo()->prepare(
                "INSERT INTO users (first_name, last_name, email, password_hash, role, status, created_at) VALUES ('A', 'B', ?, 'x', 'musteri', 'aktif', NOW())"
            )->execute([$existing->email]);
        });
    }

    #[Group('VT-02')]
    #[Group('FR-24')]
    #[Group('BR-21')]
    public function testReviewRatingOutsideOneToFiveIsRejectedWith3819(): void
    {
        $this->seedBase();
        $insert = fn (int $rating) => $this->db()->execute(
            "INSERT INTO reviews (reservation_id, customer_id, rating, comment, moderation_status, created_at) VALUES (?, ?, ?, 'x', 'yayinda', NOW())",
            [(int) $this->reservation->id, $this->customerId, $rating]
        );
        $this->assertSqlError(3819, fn () => $insert(0));
        $this->assertSqlError(3819, fn () => $insert(6));
        self::assertSame(1, $insert(5), 'Sınır değer 5 kabul edilir');
    }

    #[Group('VT-02')]
    #[Group('FR-37')]
    public function testPaymentRefundGreaterThanAmountIsRejectedWith3819(): void
    {
        $this->seedBase();
        $insert = fn (string $ref, string $amount, string $refund) => $this->db()->execute(
            "INSERT INTO payments (reservation_id, provider_ref, amount, refund_amount, currency, status, created_at) VALUES (?, ?, ?, ?, 'TRY', 'basarili', NOW())",
            [(int) $this->reservation->id, $ref, $amount, $refund]
        );
        $this->assertSqlError(3819, fn () => $insert('P-1', '100.00', '100.01'));
        self::assertSame(1, $insert('P-2', '100.00', '100.00'), 'refund_amount = amount sınırı kabul edilir');
    }

    #[Group('VT-02')]
    #[Group('BR-01')]
    public function testReservationCheckOutNotAfterCheckInIsRejectedWith3819(): void
    {
        $this->seedBase();
        $this->assertSqlError(3819, fn () => $this->insertReservation('RZ-X2', 'k-x2', '2026-12-05', '2026-12-05'));
        $this->assertSqlError(3819, fn () => $this->insertReservation('RZ-X3', 'k-x3', '2026-12-05', '2026-12-04'));
        self::assertSame(1, $this->insertReservation('RZ-X4', 'k-x4', '2026-12-05', '2026-12-06'), 'Bir gecelik konaklama kabul edilir');
    }

    #[Group('VT-02')]
    #[Group('BR-03')]
    #[Group('FR-42')]
    public function testUnitCapacityBelowOneIsRejectedWith3819(): void
    {
        $this->seedBase();
        $insert = fn (string $name, int $capacity) => $this->db()->execute(
            "INSERT INTO bookable_units (property_id, name, room_type, capacity, base_price, status) VALUES (?, ?, 'aile', ?, 500.00, 'aktif')",
            [$this->unit->propertyId, $name, $capacity]
        );
        $this->assertSqlError(3819, fn () => $insert('K0', 0));
        self::assertSame(1, $insert('K1', 1), 'capacity = 1 sınırı kabul edilir');
    }

    // ---------------------------------------------------------------- VT-03 / VT-04

    #[Group('VT-03')]
    public function testSchemaSqlFileCreatesTwentyTablesPlusMigrationsTable(): void
    {
        $this->importSqlFiles();
        $db = $this->importedDb();
        $tables = array_column($db->select(
            "SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        ), 't');
        self::assertCount(21, $tables, 'schema.sql: 20 tablo + schema_migrations; bulunan: ' . implode(',', $tables));
        self::assertContains('schema_migrations', $tables);
        self::assertSame([], array_diff(array_keys(self::parseEr()), $tables), 'ER\'deki her tablo schema.sql ile oluşmalı');

        $names = array_column($db->select('SELECT name FROM schema_migrations ORDER BY name'), 'name');
        $files = array_map('basename', glob($this->root() . '/database/migrations/*.sql') ?: []);
        sort($files);
        self::assertSame($files, $names, 'schema_migrations migration dosyalarının tamamını içermeli');
        foreach (['001_', '002_', '003_', '004_', '005_', '006_'] as $prefix) {
            self::assertNotEmpty(array_filter($names, static fn (string $n): bool => str_starts_with($n, $prefix)), $prefix . ' kayıtlı olmalı');
        }

        $migrator = new Migrator($db, $this->root() . '/database/migrations');
        self::assertSame([], $migrator->migrate(), 'schema.sql sonrası bekleyen migration kalmamalı');
    }

    /** schema.sql ile (migration-taze) kurulan veritabanında olay ENABLED durumundadır; test veritabanında ise AppTestCase kapatır. */
    #[Group('VT-03')]
    public function testCleanupEventIsEnabledInFreshSqlFileDatabase(): void
    {
        $this->importSqlFiles();
        $row = $this->importedDb()->one("SELECT STATUS AS s FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = 'ev_temizlik'");
        self::assertSame('ENABLED', $row['s'] ?? null);
    }

    #[Group('VT-03')]
    #[Group('VT-02')]
    public function testSchemaSqlFileMatchesErDiagramColumns(): void
    {
        $this->importSqlFiles();
        $rows = $this->importedDb()->select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
        );
        $actual = [];
        foreach ($rows as $row) {
            $actual[$row['t']][] = (string) $row['c'];
        }
        $problems = [];
        foreach (self::parseEr() as $table => $erColumns) {
            foreach (array_diff(array_keys($erColumns), $actual[$table] ?? []) as $column) {
                $problems[] = $table . '.' . $column . ': schema.sql ile oluşmadı';
            }
            foreach (array_diff($actual[$table] ?? [], array_keys($erColumns)) as $column) {
                $problems[] = $table . '.' . $column . ': schema.sql\'de var, ER\'de yok';
            }
        }
        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Group('VT-04')]
    #[Group('NFR-21')]
    public function testSampleDataHasEnoughUnitsRoomTypesAndCompletedReviewedReservations(): void
    {
        $this->importSqlFiles();
        $db = $this->importedDb();

        self::assertGreaterThanOrEqual(10, (int) $db->one('SELECT COUNT(*) AS n FROM bookable_units')['n'], 'En az 10 birim');
        self::assertGreaterThanOrEqual(3, (int) $db->one('SELECT COUNT(DISTINCT room_type) AS n FROM bookable_units')['n'], 'En az 3 farklı oda tipi');
        self::assertGreaterThan(0, (int) $db->one('SELECT COUNT(*) AS n FROM reviews')['n'], 'Örnek yorum olmalı');
        $bad = $db->select(
            "SELECT rv.id FROM reviews rv JOIN reservations r ON r.id = rv.reservation_id WHERE r.status <> 'tamamlandi'"
        );
        self::assertSame([], $bad, 'Her yorum Tamamlandı rezervasyona bağlı olmalı (BR-21)');
        $orphanReviews = $db->select('SELECT rv.id FROM reviews rv LEFT JOIN reservations r ON r.id = rv.reservation_id WHERE r.id IS NULL');
        self::assertSame([], $orphanReviews);
        foreach (['users', 'properties', 'reservations', 'reservation_nights', 'payments', 'reservation_charges'] as $table) {
            self::assertGreaterThan(0, (int) $db->one('SELECT COUNT(*) AS n FROM `' . $table . '`')['n'], $table . ' için örnek veri olmalı');
        }
        self::assertGreaterThanOrEqual(3, (int) $db->one("SELECT COUNT(*) AS n FROM users WHERE role = 'musteri'")['n']);
        self::assertGreaterThan(0, (int) $db->one("SELECT COUNT(*) AS n FROM users WHERE role = 'yonetici'")['n'], 'En az bir yönetici');
    }

    #[Group('VT-04')]
    #[Group('FR-18')]
    #[Group('NFR-18')]
    #[Group('NFR-21')]
    public function testSampleDataHasNoDoubleBookedNightsOrOverlappingBlockingReservations(): void
    {
        $this->importSqlFiles();
        $db = $this->importedDb();

        // ConsistencyAuditService madde 1 ve gece kaydı denetimlerinin SQL karşılığı.
        $doubleNights = $db->select(
            'SELECT unit_id, night_date, COUNT(*) AS n FROM reservation_nights GROUP BY unit_id, night_date HAVING COUNT(*) > 1'
        );
        self::assertSame([], $doubleNights, 'Aynı (unit_id, night_date) için birden fazla gece kaydı olmamalı');

        // Engelleyen: Onaylandı, veya süresi dolmamış Beklemede (BookingConflictService::isBlocking); saat sabit (FrozenClock).
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $overlaps = $db->select(
            "SELECT a.id AS a_id, b.id AS b_id, a.unit_id
             FROM reservations a JOIN reservations b ON a.unit_id = b.unit_id AND a.id < b.id
                 AND a.check_in < b.check_out AND b.check_in < a.check_out
             WHERE (a.status = 'onaylandi' OR (a.status = 'beklemede' AND (a.expires_at IS NULL OR a.expires_at > ?)))
               AND (b.status = 'onaylandi' OR (b.status = 'beklemede' AND (b.expires_at IS NULL OR b.expires_at > ?)))",
            [$now, $now]
        );
        self::assertSame([], $overlaps, 'Aynı birimde gecesi kesişen iki engelleyen rezervasyon olmamalı');

        $mismatch = $db->select(
            "SELECT r.id FROM reservations r LEFT JOIN reservation_nights n ON n.reservation_id = r.id
             WHERE r.status = 'onaylandi'
             GROUP BY r.id, r.check_in, r.check_out HAVING COUNT(n.night_date) <> DATEDIFF(r.check_out, r.check_in)"
        );
        self::assertSame([], $mismatch, 'Onaylı rezervasyonun gece kaydı sayısı = çıkış - giriş olmalı');
    }

    #[Group('VT-04')]
    #[Group('VT-02')]
    #[Group('NFR-21')]
    public function testSampleDataHasNoOrphanRowsForAnyForeignKey(): void
    {
        $this->importSqlFiles();
        $db = $this->importedDb();
        $fks = [];
        foreach (
            $db->select(
                'SELECT CONSTRAINT_NAME AS k, TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt, REFERENCED_COLUMN_NAME AS rc
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY CONSTRAINT_NAME, ORDINAL_POSITION'
            ) as $row
        ) {
            $fks[$row['k']]['table'] = (string) $row['t'];
            $fks[$row['k']]['ref'] = (string) $row['rt'];
            $fks[$row['k']]['pairs'][] = [(string) $row['c'], (string) $row['rc']];
        }
        self::assertGreaterThanOrEqual(20, count($fks), 'Şemada en az 20 FOREIGN KEY beklenir');

        $problems = [];
        foreach ($fks as $name => $fk) {
            $on = [];
            $notNull = [];
            foreach ($fk['pairs'] as [$col, $refCol]) {
                $on[] = sprintf('c.`%s` = p.`%s`', $col, $refCol);
                $notNull[] = sprintf('c.`%s` IS NOT NULL', $col);
            }
            $sql = sprintf(
                'SELECT COUNT(*) AS n FROM `%s` c LEFT JOIN `%s` p ON %s WHERE p.`%s` IS NULL AND %s',
                $fk['table'],
                $fk['ref'],
                implode(' AND ', $on),
                $fk['pairs'][0][1],
                implode(' AND ', $notNull)
            );
            $orphans = (int) ($db->one($sql)['n'] ?? -1);
            if ($orphans !== 0) {
                $problems[] = sprintf('%s (%s -> %s): %d yetim satır', $name, $fk['table'], $fk['ref'], $orphans);
            }
        }
        self::assertSame([], $problems, implode("\n", $problems));
    }

    // ---------------------------------------------------------------- yardımcılar

    private function db(): MySqlDatabase
    {
        return $this->c->mysqlDatabase();
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * ER diyagramını docs/tasarim.md'den okur: tablo (küçük harf) => sütun => tip, anahtar işaretleri, not.
     *
     * @return array<string, array<string, array{type: string, keys: list<string>, note: string}>>
     */
    private static function parseEr(): array
    {
        if (self::$er !== null) {
            return self::$er;
        }
        $doc = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/tasarim.md');
        if (preg_match('/```mermaid\s+erDiagram\s(.*?)```/s', $doc, $block) !== 1) {
            self::fail('docs/tasarim.md içinde erDiagram bloğu bulunamadı');
        }
        $er = [];
        $current = null;
        foreach (preg_split('/\R/', $block[1]) ?: [] as $line) {
            if (preg_match('/^\s*([A-Z_]+)\s*\{\s*$/', $line, $m) === 1) {
                $current = strtolower($m[1]);
                $er[$current] = [];
                continue;
            }
            if (preg_match('/^\s*\}\s*$/', $line) === 1) {
                $current = null;
                continue;
            }
            if ($current === null) {
                continue;
            }
            if (preg_match('/^\s*(\w+)\s+(\w+)((?:\s+(?:PK|FK|UK),?)*)\s*(?:"([^"]*)")?\s*$/', $line, $m) !== 1) {
                self::fail('ER satırı çözümlenemedi (' . $current . '): ' . trim($line));
            }
            preg_match_all('/PK|FK|UK/', $m[3], $keys);
            $er[$current][$m[2]] = ['type' => $m[1], 'keys' => $keys[0], 'note' => $m[4] ?? ''];
        }

        return self::$er = $er;
    }

    /** @return array<string, array<string, array{data_type: string, nullable: string, precision: mixed, scale: mixed, enum: list<string>}>> */
    private function dbColumns(): array
    {
        $out = [];
        foreach (
            $this->db()->select(
                'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS dt, COLUMN_TYPE AS ct, IS_NULLABLE AS nl,
                    NUMERIC_PRECISION AS np, NUMERIC_SCALE AS ns
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION'
            ) as $row
        ) {
            $enum = [];
            if (strtolower((string) $row['dt']) === 'enum') {
                preg_match_all("/'((?:[^']|'')*)'/", (string) $row['ct'], $m);
                $enum = array_map(static fn (string $v): string => str_replace("''", "'", $v), $m[1]);
            }
            $out[(string) $row['t']][(string) $row['c']] = [
                'data_type' => strtolower((string) $row['dt']),
                'nullable' => (string) $row['nl'],
                'precision' => $row['np'],
                'scale' => $row['ns'],
                'enum' => $enum,
            ];
        }

        return $out;
    }

    private function seedBase(): void
    {
        $host = $this->user(Role::IlanSahibi);
        $this->customerId = (int) $this->user()->id;
        $this->unit = $this->unit((int) $this->property((int) $host->id)->id);
        $this->reservation = $this->book($this->customerId, $this->unit, '2026-11-10', '2026-11-12');
    }

    private function insertProperty(int $ownerId): int
    {
        return $this->db()->execute(
            "INSERT INTO properties (owner_id, name, type, description, address, city, booking_mode, cancellation_policy, status)
             VALUES (?, 'Yetim', 'otel', 'açıklama', 'adres', 'Trabzon', 'aninda', 'orta', 'aktif')",
            [$ownerId]
        );
    }

    private function insertReservation(string $no, string $key, string $in, string $out, ?int $unitId = null): int
    {
        return $this->db()->execute(
            "INSERT INTO reservations (reservation_no, customer_id, unit_id, check_in, check_out, guest_count, status, total_price, cancellation_policy,
                 idempotency_key, contact_name, contact_phone, refund_amount, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, 'beklemede', 100.00, 'orta', ?, 'Test', '0532 000 00 00', 0.00, NOW(), NOW())",
            [$no, $this->customerId, $unitId ?? $this->unit->id, $in, $out, $key]
        );
    }

    private function assertSqlError(int $driverCode, callable $action): void
    {
        try {
            $action();
        } catch (PDOException $e) {
            self::assertSame($driverCode, (int) ($e->errorInfo[1] ?? 0), 'Beklenen MySQL hata kodu ' . $driverCode . ': ' . $e->getMessage());

            return;
        }
        self::fail('MySQL hata ' . $driverCode . ' ile reddetmeliydi');
    }

    private static function serverPdo(): PDO
    {
        $get = static fn (string $n, string $d): string => is_string(getenv($n)) && getenv($n) !== '' ? (string) getenv($n) : $d;
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $get('EVOTEL_TEST_DB_HOST', '127.0.0.1'), (int) $get('EVOTEL_TEST_DB_PORT', '3306'));

        return new PDO($dsn, $get('EVOTEL_TEST_DB_USER', 'root'), $get('EVOTEL_TEST_DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
        ]);
    }

    private function importedDb(): MySqlDatabase
    {
        $s = $this->c->settings;

        return new MySqlDatabase($s->dbHost, $s->dbPort, self::SQL_FILE_DB, $s->dbUser, $s->dbPassword);
    }

    /** database/schema.sql ve ornek-veri.sql, 'evotel' adı yerine ayrı bir test veritabanına içe aktarılır (süreçte bir kez). */
    private function importSqlFiles(): void
    {
        if (self::$sqlFilesImported) {
            return;
        }
        $pdo = self::serverPdo();
        $pdo->exec('DROP DATABASE IF EXISTS `' . self::SQL_FILE_DB . '`');
        self::$sqlFilesImported = true; // yarım kalsa da tearDownAfterClass temizler
        foreach (['schema.sql', 'ornek-veri.sql'] as $file) {
            $sql = (string) file_get_contents($this->root() . '/database/' . $file);
            $sql = preg_replace('/^(CREATE DATABASE IF NOT EXISTS|USE)\s+evotel\b/mi', '$1 ' . self::SQL_FILE_DB, $sql, -1, $count) ?? '';
            self::assertGreaterThan(0, $count, $file . ' içinde veritabanı adı değiştirilemedi');
            if ($file === 'schema.sql') {
                // schema.sql DELIMITER satırları içerir (istemci komutu); Migrator ile aynı bölücü kullanılır.
                foreach (Migrator::splitStatements($sql) as $part) {
                    $pdo->exec($part);
                }
                continue;
            }
            $statement = $pdo->query($sql);
            if ($statement !== false) {
                do {
                    // her sonuç kümesi tüketilir; sonraki ifadelerdeki hata burada istisna olarak yükselir
                } while ($statement->nextRowset());
            }
            $statement = null;
        }
    }
}
