<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * bin/ornek-veri-bol.php çıktısı: phpMyAdmin sınırına uygun parçalar, orijinalle aynı INSERT/tuple sayısı.
 * Dosyalar satır satır okunur (32 MB belleğe alınmaz). MySQL gerekmez.
 */
final class SampleDataSplitTest extends TestCase
{
    private const SINIR = 1_900_000;
    private const TUPLE = "/\\((?:[^()']++|'(?:[^'\\\\]++|\\\\.|'')*+')*+\\)/s";

    private string $kok;

    protected function setUp(): void
    {
        $this->kok = dirname(__DIR__, 2);
    }

    /** @return list<string> */
    private function parcalar(): array
    {
        $liste = glob($this->kok . '/database/ornek-veri-parcalar/ornek-veri-*.sql') ?: [];
        sort($liste);
        self::assertNotSame([], $liste, 'Parça dosyaları yok: composer ornek-veri:bol');

        return $liste;
    }

    /** @return array{insert: int, tuple: int, tablolar: array<string, int>} */
    private function say(string $dosya): array
    {
        $insert = 0;
        $tuple = 0;
        $tablolar = [];
        $h = fopen($dosya, 'rb');
        self::assertNotFalse($h);
        while (($satir = fgets($h)) !== false) {
            if (!str_starts_with($satir, 'INSERT INTO ')) {
                continue;
            }
            $insert++;
            $konum = strpos($satir, ' VALUES ');
            self::assertNotFalse($konum);
            preg_match('/^INSERT INTO `(\w+)`/', $satir, $m);
            $n = (int) preg_match_all(self::TUPLE, substr($satir, $konum + 8), $e);
            $tuple += $n;
            $tablolar[$m[1]] = ($tablolar[$m[1]] ?? 0) + $n;
        }
        fclose($h);

        return ['insert' => $insert, 'tuple' => $tuple, 'tablolar' => $tablolar];
    }

    public function testEveryPartIsWithinLimitAndSelfContained(): void
    {
        $liste = $this->parcalar();
        $toplam = count($liste);
        foreach ($liste as $i => $dosya) {
            self::assertLessThanOrEqual(self::SINIR, filesize($dosya), basename($dosya) . ' sınırı aşıyor');
            $icerik = (string) file_get_contents($dosya);
            self::assertStringContainsString('Parça ' . ($i + 1) . ' / ' . $toplam, $icerik);
            self::assertStringContainsString('USE evotel;', $icerik);
            self::assertStringContainsString('SET FOREIGN_KEY_CHECKS=0;', $icerik);
            self::assertStringContainsString('SET NAMES utf8mb4', $icerik);
            self::assertStringContainsString('SET FOREIGN_KEY_CHECKS=1;', $icerik);
            self::assertStringNotContainsString("\r", $icerik, 'LF satır sonu');
            self::assertStringEndsWith("SET FOREIGN_KEY_CHECKS=1;\n", $icerik);
        }
    }

    public function testPartsHoldTheSameStatementsAndRowsAsTheOriginal(): void
    {
        $orijinal = $this->say($this->kok . '/database/ornek-veri.sql');
        $insert = 0;
        $tuple = 0;
        $tablolar = [];
        foreach ($this->parcalar() as $dosya) {
            $s = $this->say($dosya);
            $insert += $s['insert'];
            $tuple += $s['tuple'];
            foreach ($s['tablolar'] as $t => $n) {
                $tablolar[$t] = ($tablolar[$t] ?? 0) + $n;
            }
        }
        self::assertGreaterThanOrEqual($orijinal['insert'], $insert, 'Bölme INSERT sayısını azaltamaz');
        self::assertSame($orijinal['tuple'], $tuple, 'Toplam satır (tuple) sayısı');
        ksort($tablolar);
        ksort($orijinal['tablolar']);
        self::assertSame($orijinal['tablolar'], $tablolar, 'Tablo başına satır sayısı');
        self::assertGreaterThan(20000, $tuple);
    }
}
