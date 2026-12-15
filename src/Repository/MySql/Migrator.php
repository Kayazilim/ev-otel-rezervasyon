<?php

declare(strict_types=1);

namespace App\Repository\MySql;

use App\Exception\PersistenceException;
use PDOException;

/**
 * SQL migration çalıştırıcısı: database/migrations/*.sql dosyalarını ad sırasıyla bir kez uygular
 * ve uygulananları schema_migrations tablosuna yazar (bin/migrate.php).
 */
final class Migrator
{
    public function __construct(private readonly MySqlDatabase $db, private readonly string $directory)
    {
    }

    /** @return list<string> bu çalıştırmada uygulanan dosyalar */
    public function migrate(): array
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB');
        $applied = array_column($this->db->select('SELECT name FROM schema_migrations'), 'name');
        $files = glob($this->directory . '/*.sql') ?: [];
        sort($files);
        $done = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }
            foreach (self::splitStatements((string) file_get_contents($file)) as $statement) {
                $this->db->exec($statement);
            }
            $this->db->execute('INSERT INTO schema_migrations (name, applied_at) VALUES (?, NOW())', [$name]);
            $done[] = $name;
        }

        return $done;
    }

    /**
     * Tüm tabloları siler ve migration'ları baştan uygular.
     *
     * @return list<string>
     */
    public function fresh(): array
    {
        // Görünüm, saklı yordam ve olaylar tablolardan bağımsız nesnelerdir; önce onlar silinir (tetikleyiciler tabloyla birlikte gider).
        foreach ($this->objectNames("SHOW FULL TABLES WHERE Table_type = 'VIEW'") as $view) {
            $this->db->exec('DROP VIEW IF EXISTS `' . $view . '`');
        }
        foreach ($this->objectNames('SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = \'PROCEDURE\'') as $routine) {
            $this->db->exec('DROP PROCEDURE IF EXISTS `' . $routine . '`');
        }
        foreach ($this->objectNames('SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()') as $event) {
            $this->db->exec('DROP EVENT IF EXISTS `' . $event . '`');
        }
        $this->withoutForeignKeys(function (): void {
            foreach ($this->tables(true) as $table) {
                $this->db->exec('DROP TABLE IF EXISTS `' . $table . '`');
            }
        });

        return $this->migrate();
    }

    /**
     * Şemayı koruyup verileri siler ve kimlik sayaçlarını 1'e çeker (örnek veri yüklemeden önce ve her test başında).
     * Hız için yalnızca dolu ya da sayacı ilerlemiş tablolara dokunulur (TRUNCATE, tablo dosyasını yeniden oluşturduğu için yavaştır).
     */
    public function truncateAll(): void
    {
        $tables = $this->tables(false);
        if ($tables === []) {
            return;
        }
        $exists = array_map(fn (string $t): string => "SELECT '" . $t . "' AS tablo FROM DUAL WHERE EXISTS (SELECT 1 FROM `" . $t . '`)', $tables);
        $nonEmpty = array_column($this->db->select(implode(' UNION ALL ', $exists)), 'tablo');
        $advanced = $this->tablesWithAdvancedCounter();

        $this->withoutForeignKeys(function () use ($tables, $nonEmpty, $advanced): void {
            foreach ($tables as $table) {
                if (in_array($table, $nonEmpty, true)) {
                    $this->db->exec('DELETE FROM `' . $table . '`');
                }
                if (in_array($table, $advanced, true)) {
                    $this->db->exec('ALTER TABLE `' . $table . '` AUTO_INCREMENT = 1');
                }
            }
        });
    }

    /** @return list<string> AUTO_INCREMENT sayacı 1'den büyük olan tablolar */
    private function tablesWithAdvancedCounter(): array
    {
        try {
            // MySQL 8 information_schema istatistiklerini önbellekler; anlık değer için önbellek kapatılır (MariaDB'de değişken yoktur, zaten anlıktır).
            $this->db->exec('SET SESSION information_schema_stats_expiry = 0');
        } catch (PDOException) {
        }
        $rows = $this->db->select(
            'SELECT TABLE_NAME AS tablo FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND AUTO_INCREMENT > 1'
        );

        return array_values(array_filter(array_map(fn (array $r): string => (string) $r['tablo'], $rows), fn (string $t): bool => $t !== 'schema_migrations'));
    }

    /** @return list<string> */
    private function tables(bool $includeMigrations): array
    {
        $tables = [];
        // Görünümler veri tutmaz; boşaltma ve silme yalnızca gerçek tablolar için yapılır.
        foreach ($this->objectNames("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $name) {
            if ($includeMigrations || $name !== 'schema_migrations') {
                $tables[] = $name;
            }
        }

        return $tables;
    }

    /**
     * Sorgunun ilk sütunundaki nesne adlarını döndürür; adlar SQL'e eklendiği için biçimi doğrulanır.
     *
     * @return list<string>
     */
    private function objectNames(string $sql): array
    {
        $names = [];
        foreach ($this->db->select($sql) as $row) {
            $name = (string) array_values($row)[0];
            if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                throw new PersistenceException('Beklenmeyen nesne adı: ' . $name);
            }
            $names[] = $name;
        }

        return $names;
    }

    private function withoutForeignKeys(callable $fn): void
    {
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $fn();
        } finally {
            $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * SQL dosyasını komutlara böler. Komut, satır sonunda geçerli ayraçla biter (varsayılan ';').
     * mysql istemcisi ve phpMyAdmin ile aynı biçimde `DELIMITER $$` ... `DELIMITER ;` satırları desteklenir:
     * saklı yordam, tetikleyici ve olay gövdelerindeki ';' komutu bölmez; DELIMITER satırları sunucuya gönderilmez.
     * `DELIMITER $$ -- açıklama` biçimi (ayraçtan sonra satır sonu açıklaması) da DELIMITER satırı olarak tanınır.
     *
     * Bilinen sınırlamalar (bu bölücü SQL ayrıştırıcısı değildir; migration yazarken şunlara uyulur):
     *  a) Yalnızca satırı "--" ile BAŞLAYAN satırlar açıklamadır ve atılır. Satır sonundaki "-- açıklama" komutun
     *     içinde kalır (sunucu onu açıklama sayar); ayraç o açıklamanın arkasındaysa satır ayraçla bitmediği için
     *     komut kapanmaz. Ayraçtan sonra açıklama yazılmaz.
     *  b) Dize sabitleri izlenmez: çok satırlı bir dizenin içinde satır başında "--" varsa o satır atılır; satır sonu
     *     ayraçla bitiyorsa komut dizenin ortasında bölünür. Çok satırlı dize sabiti kullanılmaz.
     *  c) "#" açıklamaları ve slash-yıldız blok açıklamaları tanınmaz; olduğu gibi sunucuya gönderilir (içlerindeki
     *     satır sonu ayraçları komutu bitirir). Yalnızca "--" açıklaması kullanılır.
     *  d) DELIMITER yalnızca komutlar arasında (tampon boşken) tanınır.
     * Bu davranışlar MigratorSplitTest ile sabitlenmiştir.
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $delimiter = ';';
        $statements = [];
        $buffer = '';
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            $trimmed = trim($line);
            if (str_starts_with($trimmed, '--')) {
                continue;
            }
            if ($buffer === '') {
                if ($trimmed === '') {
                    continue;
                }
                if (preg_match('/^DELIMITER\s+(\S+)(?:\s+--.*)?$/i', $trimmed, $m) === 1) {
                    $delimiter = $m[1];
                    continue;
                }
            }
            $buffer .= ($buffer === '' ? '' : "\n") . rtrim($line);
            if (str_ends_with($buffer, $delimiter)) {
                $statement = trim(substr($buffer, 0, -strlen($delimiter)));
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
            }
        }
        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }

        return $statements;
    }
}
