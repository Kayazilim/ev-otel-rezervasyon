<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use App\Repository\MySql\Migrator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Migrator::splitStatements: ';' ile bölme ve mysql istemcisi uyumlu DELIMITER desteği (veritabanı gerekmez).
 */
#[Group('VT-03')]
#[Group('NFR-20')]
final class MigratorSplitTest extends TestCase
{
    public function testSplitsOnSemicolonAtLineEndAndSkipsComments(): void
    {
        $sql = "-- açıklama\nCREATE TABLE a (\n    id INT -- satır sonu açıklaması\n);\n\n-- başka\nINSERT INTO a VALUES (1);\n";
        self::assertSame(
            ["CREATE TABLE a (\n    id INT -- satır sonu açıklaması\n)", 'INSERT INTO a VALUES (1)'],
            Migrator::splitStatements($sql)
        );
    }

    public function testKeepsLastStatementWithoutTrailingSemicolon(): void
    {
        self::assertSame(['SELECT 1', 'SELECT 2'], Migrator::splitStatements("SELECT 1;\nSELECT 2"));
    }

    public function testDelimiterBlockKeepsInnerSemicolonsAndHidesDelimiterLines(): void
    {
        $sql = <<<'SQL'
        CREATE VIEW v AS SELECT 1;
        DELIMITER $$
        -- gövde açıklaması
        CREATE TRIGGER t BEFORE UPDATE ON x FOR EACH ROW
        BEGIN
            IF NEW.a <> OLD.a THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'hata';
            END IF;
        END$$
        DROP TRIGGER IF EXISTS t2$$
        DELIMITER ;
        INSERT INTO schema_migrations VALUES ('x');
        SQL;
        $parts = Migrator::splitStatements($sql);
        self::assertCount(4, $parts);
        self::assertSame('CREATE VIEW v AS SELECT 1', $parts[0]);
        self::assertStringStartsWith('CREATE TRIGGER t BEFORE UPDATE', $parts[1]);
        self::assertStringEndsWith('END', $parts[1]);
        self::assertStringContainsString("MESSAGE_TEXT = 'hata';\n", $parts[1]);
        self::assertSame('DROP TRIGGER IF EXISTS t2', $parts[2]);
        self::assertSame("INSERT INTO schema_migrations VALUES ('x')", $parts[3]);
        foreach ($parts as $part) {
            self::assertStringNotContainsString('DELIMITER', $part);
        }
    }

    public function testDelimiterIsCaseInsensitiveAndWorksWithCrLf(): void
    {
        $parts = Migrator::splitStatements("delimiter //\r\nCREATE PROCEDURE p() BEGIN SELECT 1; END//\r\nDelimiter ;\r\nSELECT 2;\r\n");
        self::assertSame(['CREATE PROCEDURE p() BEGIN SELECT 1; END', 'SELECT 2'], $parts);
    }

    public function testDelimiterLineMayCarryTrailingComment(): void
    {
        $parts = Migrator::splitStatements("DELIMITER $$ -- gövde için\nCREATE PROCEDURE p() BEGIN SELECT 1; END$$\nDELIMITER ; -- geri\nSELECT 2;\n");
        self::assertSame(['CREATE PROCEDURE p() BEGIN SELECT 1; END', 'SELECT 2'], $parts);
    }

    /** Sınırlama (a): satır sonu açıklamasından sonra ayraç yoksa komut kapanmaz; açıklama komutun içinde kalır. */
    public function testDocumentedLimitTrailingCommentAfterDelimiterKeepsStatementOpen(): void
    {
        self::assertSame(["SELECT 1; -- not\nSELECT 2"], Migrator::splitStatements("SELECT 1; -- not\nSELECT 2;\n"));
    }

    /** Sınırlama (b): dize sabitleri izlenmez; içerideki satır başı "--" atılır, satır sonu ayracı dizeyi böler. */
    public function testDocumentedLimitMultilineStringLiteralIsNotTracked(): void
    {
        self::assertSame(["INSERT INTO t VALUES ('a\nc')"], Migrator::splitStatements("INSERT INTO t VALUES ('a\n-- b\nc');\n"));
        self::assertSame(["INSERT INTO t VALUES ('a", "b')"], Migrator::splitStatements("INSERT INTO t VALUES ('a;\nb');\n"));
    }

    /** Sınırlama (c): "#" ve slash-yıldız açıklamaları tanınmaz; ayraç içlerinde de komutu bitirir. */
    public function testDocumentedLimitHashAndBlockCommentsAreNotRecognised(): void
    {
        self::assertSame(['# not', 'SELECT 1'], Migrator::splitStatements("# not;\nSELECT 1;\n"));
        self::assertSame(['/* a', "b */\nSELECT 1"], Migrator::splitStatements("/* a;\nb */\nSELECT 1;\n"));
    }

    /** Sınırlama (d): DELIMITER yalnızca komutlar arasında tanınır; komutun ortasındaki satır komutun parçasıdır. */
    public function testDocumentedLimitDelimiterInsideStatementIsNotRecognised(): void
    {
        self::assertSame(["SELECT 1\nDELIMITER $$\n, 2"], Migrator::splitStatements("SELECT 1\nDELIMITER $$\n, 2;\n"));
    }

    public function testExistingMigrationsSplitExactlyLikeTheOldRegexSplitter(): void
    {
        $dir = dirname(__DIR__, 3) . '/database/migrations';
        foreach (['001_kullanicilar.sql', '002_ilanlar.sql', '003_rezervasyonlar.sql', '004_etkilesim.sql'] as $file) {
            $sql = (string) file_get_contents($dir . '/' . $file);
            $lines = array_filter(preg_split('/\R/', $sql) ?: [], fn (string $l): bool => !str_starts_with(ltrim($l), '--'));
            $old = array_values(array_filter(
                array_map('trim', preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: []),
                fn (string $x): bool => $x !== ''
            ));
            self::assertNotSame([], $old);
            self::assertSame($old, Migrator::splitStatements($sql), $file . ': 001-004 önceki bölücüyle aynı komutları üretmeli');
        }
    }

    public function testGelismisMigrationSplitsIntoExpectedObjects(): void
    {
        $parts = Migrator::splitStatements((string) file_get_contents(dirname(__DIR__, 3) . '/database/migrations/005_gelismis.sql'));
        $pattern = '/^(CREATE OR REPLACE VIEW|CREATE PROCEDURE|CREATE TRIGGER|CREATE EVENT|DROP \w+).*$/s';
        $kinds = array_map(static fn (string $p): string => (string) preg_replace($pattern, '$1', $p), $parts);
        self::assertSame(3, count(array_keys($kinds, 'CREATE OR REPLACE VIEW', true)));
        self::assertSame(1, count(array_keys($kinds, 'CREATE PROCEDURE', true)));
        self::assertSame(3, count(array_keys($kinds, 'CREATE TRIGGER', true)));
        self::assertSame(1, count(array_keys($kinds, 'CREATE EVENT', true)));
        foreach ($parts as $part) {
            self::assertStringNotContainsString('DELIMITER', $part);
            self::assertStringNotContainsString('$$', $part);
        }
    }
}
