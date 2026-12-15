<?php

declare(strict_types=1);

/*
 * database/ornek-veri.sql (~32 MB) dosyasını phpMyAdmin yükleme sınırına (WAMP varsayılanı upload_max_filesize = 2 MB)
 * takılmayacak küçük parçalara böler: database/ornek-veri-parcalar/ornek-veri-01.sql, -02.sql, ...
 *
 *   php bin/ornek-veri-bol.php                 -> varsayılan sınırla böler
 *   php bin/ornek-veri-bol.php --boyut=1500000 -> parça başına en çok bu kadar bayt
 *   composer ornek-veri:bol
 *
 * Kurallar:
 *  - Bölme yalnızca INSERT deyimi sınırında yapılır. Tek INSERT parça sınırından büyükse çok satırlı VALUES listesi
 *    tuple (satır) sınırından iki veya daha fazla INSERT'e bölünür; tırnak içindeki parantez/virgül tuple sınırı sayılmaz.
 *  - Her parça bağımsızdır: orijinalin oturum başlığı (USE, SET NAMES, FOREIGN_KEY_CHECKS=0 ...) ve kapanışı
 *    (eski değerleri geri yükleme, FOREIGN_KEY_CHECKS=1) her parçaya eklenir. Parçalar sırayla içe aktarılır.
 *  - Parçalarda LOCK/UNLOCK TABLES ve DISABLE/ENABLE KEYS yoktur (bir tablo iki parçaya düşebilir; kilit parça
 *    sınırını aşamaz). Veri bakımından fark yoktur; yalnızca yükleme hızı için bir ipucudur.
 *
 * Varsayılan sınır 1.900.000 bayt: phpMyAdmin/PHP varsayılanı 2 MB = 2.097.152 bayt; yaklaşık %9 pay, form
 * üstbilgisi ve farklı MB tanımları (2.000.000) için bırakıldı. Sayı kod kuralındaki "ayar" değil, bu betiğin
 * yardımcı sabitidir; komut satırından değiştirilebilir.
 */

const VARSAYILAN_BOYUT = 1_900_000;

/** Bir VALUES tuple'ı: (...) ; tırnaklı metin içindeki ')' ve ',' atlanır. */
const TUPLE_DESENI = "/\\((?:[^()']++|'(?:[^'\\\\]++|\\\\.|'')*+')*+\\)/s";

$kok = dirname(__DIR__);
$secenek = getopt('', ['boyut::', 'kaynak::', 'hedef::']);
$sinir = isset($secenek['boyut']) ? (int) $secenek['boyut'] : VARSAYILAN_BOYUT;
$kaynak = is_string($secenek['kaynak'] ?? null) ? $secenek['kaynak'] : $kok . '/database/ornek-veri.sql';
$hedef = is_string($secenek['hedef'] ?? null) ? $secenek['hedef'] : $kok . '/database/ornek-veri-parcalar';
if ($sinir < 10_000) {
    fwrite(STDERR, "--boyut en az 10000 olmalı.\n");
    exit(1);
}

$in = fopen($kaynak, 'rb');
if ($in === false) {
    fwrite(STDERR, "Kaynak açılamadı: $kaynak\n");
    exit(1);
}

$baslik = '';
$kapanis = '';
$insertler = [];
$bolum = 'baslik';
while (($satir = fgets($in)) !== false) {
    if ($bolum === 'baslik') {
        if (str_starts_with($satir, 'LOCK TABLES')) {
            $bolum = 'govde';
        } else {
            $baslik .= $satir;
            continue;
        }
    }
    if (str_starts_with($satir, '/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE')) {
        $bolum = 'kapanis';
    }
    if ($bolum === 'kapanis') {
        $kapanis .= $satir;
    } elseif (str_starts_with($satir, 'INSERT INTO ')) {
        $insertler[] = rtrim($satir, "\r\n");
    }
}
fclose($in);
if ($baslik === '' || $kapanis === '' || $insertler === []) {
    fwrite(STDERR, "Beklenen yapı bulunamadı (başlık, INSERT, kapanış).\n");
    exit(1);
}

/** @return array{0: string, 1: list<string>} [önek, tuple listesi] */
function insertiAyir(string $sql): array
{
    $konum = strpos($sql, ' VALUES ');
    if ($konum === false || !str_ends_with($sql, ';')) {
        fwrite(STDERR, "Tanınmayan INSERT: " . substr($sql, 0, 80) . "\n");
        exit(1);
    }
    $onek = substr($sql, 0, $konum + 8);
    $degerler = substr($sql, $konum + 8, -1);
    preg_match_all(TUPLE_DESENI, $degerler, $eslesme);
    $tuplelar = $eslesme[0];
    if (implode(',', $tuplelar) !== $degerler) {
        fwrite(STDERR, "Tuple ayrıştırma tutarsız: " . substr($sql, 0, 80) . "\n");
        exit(1);
    }

    return [$onek, $tuplelar];
}

$bos = strlen($baslik) + strlen($kapanis) + 200; // 200: "Parça N / M" yorum payı
$parcalar = [];
$mevcut = [];
$boyut = $bos;
foreach ($insertler as $sql) {
    $uzunluk = strlen($sql) + 1;
    if ($boyut + $uzunluk <= $sinir) {
        $mevcut[] = $sql;
        $boyut += $uzunluk;
        continue;
    }
    if ($bos + $uzunluk <= $sinir) {
        // Tek başına bir parçaya sığar: bölmeden yeni parça aç.
        $parcalar[] = $mevcut;
        $mevcut = [$sql];
        $boyut = $bos + $uzunluk;
        continue;
    }
    [$onek, $tuplelar] = insertiAyir($sql);
    $grup = [];
    $grupBoyut = strlen($onek) + 2;
    foreach ($tuplelar as $tuple) {
        $t = strlen($tuple) + 1;
        if ($bos + strlen($onek) + 2 + $t > $sinir) {
            fwrite(STDERR, "Tek tuple sınırdan büyük; --boyut artırın.\n");
            exit(1);
        }
        if ($grup !== [] && $boyut + $grupBoyut + $t > $sinir) {
            $mevcut[] = $onek . implode(',', $grup) . ';';
            $parcalar[] = $mevcut;
            $mevcut = [];
            $boyut = $bos;
            $grup = [];
            $grupBoyut = strlen($onek) + 2;
        }
        $grup[] = $tuple;
        $grupBoyut += $t;
    }
    if ($grup !== []) {
        $mevcut[] = $onek . implode(',', $grup) . ';';
        $boyut += $grupBoyut;
    }
}
if ($mevcut !== []) {
    $parcalar[] = $mevcut;
}
$parcalar = array_values(array_filter($parcalar, static fn (array $p): bool => $p !== []));

if (!is_dir($hedef) && !mkdir($hedef, 0777, true)) {
    fwrite(STDERR, "Hedef klasör oluşturulamadı.\n");
    exit(1);
}
foreach (glob($hedef . '/ornek-veri-*.sql') ?: [] as $eski) {
    unlink($eski);
}

$toplam = count($parcalar);
$enBuyuk = 0;
foreach ($parcalar as $i => $deyimler) {
    $no = $i + 1;
    $metin = "-- EvOtel örnek veri · Parça $no / $toplam. Önce database/schema.sql ve önceki parçalar içe aktarılmalıdır.\n"
        . "-- Kaynak: database/ornek-veri.sql (php bin/ornek-veri-bol.php ile bölündü). Parçalar sırayla (01, 02, ...) yüklenir.\n"
        . $baslik . "\n" . implode("\n", $deyimler) . "\n\n" . $kapanis;
    $metin = str_replace("\r\n", "\n", $metin);
    $ad = sprintf('%s/ornek-veri-%02d.sql', $hedef, $no);
    file_put_contents($ad, $metin);
    $enBuyuk = max($enBuyuk, strlen($metin));
    echo sprintf("%s  %d bayt, %d deyim\n", basename($ad), strlen($metin), count($deyimler));
}
echo "Toplam $toplam parça; en büyük $enBuyuk bayt (sınır $sinir).\n";
