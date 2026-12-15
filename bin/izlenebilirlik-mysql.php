<?php

declare(strict_types=1);

/*
 * MySQL veri tabanı izlenebilirlik dosyasını üretir (docs/izlenebilirlik-mysql.md).
 *
 *   composer test:mysql:izlenebilirlik
 *   php bin/izlenebilirlik-mysql.php --sonuc=mysql.xml [--sonuc-json=json.xml] [--surum="MySQL 8.0.x, 127.0.0.1:3306, root, utf8mb4, InnoDB"] [--cikti=dosya.md]
 *
 * Kaynaklar:
 *   - --sonuc      (zorunlu): MySQL modunda üretilen phpunit --log-junit çıktısı
 *   - --sonuc-json (isteğe bağlı): aynı testlerin JSON modundaki junit çıktısı
 *   - --surum      (isteğe bağlı): junit sunucu sürümünü taşımadığından elle verilen sunucu/bağlantı bilgisi
 *   - testler: #[Group('VT-01')], #[Group('mysql')], #[Group('FR-18')] öznitelikleri ve test adlarındaki kodlar
 *   - docs/srs.md: SRS kodlarının açıklamaları
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$options = getopt('', ['sonuc:', 'sonuc-json::', 'surum::', 'cikti::']);
$mysqlPath = isset($options['sonuc']) && is_string($options['sonuc']) ? $options['sonuc'] : '';
if ($mysqlPath === '' || !is_file($mysqlPath)) {
    fwrite(STDERR, "Kullanım: php bin/izlenebilirlik-mysql.php --sonuc=<MySQL junit xml> [--sonuc-json=<JSON junit xml>] [--surum=\"...\"] [--cikti=dosya]\n");
    exit(1);
}
$jsonPath = isset($options['sonuc-json']) && is_string($options['sonuc-json']) ? $options['sonuc-json'] : '';
$version = isset($options['surum']) && is_string($options['surum']) ? $options['surum'] : '';
$output = isset($options['cikti']) && is_string($options['cikti']) && $options['cikti'] !== ''
    ? $options['cikti']
    : $root . '/docs/izlenebilirlik-mysql.md';

/** Ders şartı kodları (VT-01..VT-08). */
$courseCodes = [
    'VT-01' => 'MySQL bağlantısı (root, boş şifre, utf8mb4, InnoDB)',
    'VT-02' => '3NF tablolar ve ER diyagramına uyum (docs/tasarim.md Bölüm 3); PK/FK/UK/CHECK kısıtları',
    'VT-03' => 'Tabloları oluşturan SQL dosyası (database/migrations/*.sql, database/schema.sql)',
    'VT-04' => 'Örnek veri dosyası (database/ornek-veri.sql)',
    'VT-05' => 'En az bir JOIN\'li sorgu (database/sorgular/doluluk-gelir-raporu.sql, reportRows)',
    'VT-06' => 'İndeks kullanımı ve gerekçesi (EXPLAIN; docs/veritabani.md)',
    'VT-07' => 'Koşullu UPDATE ve etkilenen satır sayısı kontrolü (updateStatusIf)',
    'VT-08' => 'Transaction ve satır kilidi (SELECT ... FOR UPDATE, ROLLBACK, kilit zaman aşımı)',
];

// ------------------------------------------------------------------ 1) SRS kodları
$srs = (string) file_get_contents($root . '/docs/srs.md');
$requirements = [];
$short = static function (string $text): string {
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace(['**', '`'], '', $text))) ?? '');

    return mb_strlen($text) > 120 ? rtrim(mb_substr($text, 0, 117)) . '…' : $text;
};
if (preg_match_all('/\|\s*\*\*Gereksinim No\*\*\s*\|\s*\*\*((?:FR|NFR)-\d+)\*\*\s*\|(.*?)\|\s*\*\*Açıklama\*\*\s*\|\s*(.*?)\s*\|\s*$/msu', $srs, $m, PREG_SET_ORDER)) {
    foreach ($m as [, $code, , $text]) {
        $requirements[$code] ??= $short($text);
    }
}
if (preg_match_all('/^\|\s*\*\*((?:BR|AC|CS|T)-\d+)\*\*\s*\|\s*(.*?)\s*\|/mu', $srs, $m, PREG_SET_ORDER)) {
    foreach ($m as [, $code, $text]) {
        $requirements[$code] ??= $short($text);
    }
}
if (preg_match_all('/^#{2,4}\s+[\d.]+\s+Senaryo\s+(UC-\d+):\s*(.+)$/mu', $srs, $m, PREG_SET_ORDER)) {
    foreach ($m as [, $code, $text]) {
        $requirements[$code] ??= $short($text);
    }
}
$categories = ['FR', 'NFR', 'BR', 'AC', 'UC', 'CS', 'T'];
$categoryOf = static fn (string $code): string => explode('-', $code)[0];
uksort($requirements, static function (string $a, string $b) use ($categories, $categoryOf): int {
    $order = array_flip($categories);

    return [$order[$categoryOf($a)] ?? 99, (int) explode('-', $a)[1]] <=> [$order[$categoryOf($b)] ?? 99, (int) explode('-', $b)[1]];
});

// ------------------------------------------------------------------ 2) testler, grupları ve kodları
$tests = []; // "Sınıf::metot" => ['codes' => list<string>, 'mysql' => bool]
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/tests', FilesystemIterator::SKIP_DOTS));
$classes = [];
foreach ($files as $file) {
    if (!str_ends_with($file->getFilename(), 'Test.php')) {
        continue;
    }
    $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $root . '/tests/')), -4);
    $classes[] = 'Tests\\' . str_replace('/', '\\', $relative);
}
sort($classes);
$codePattern = '/^(?:(?:FR|NFR|BR|AC|CS|T|UC)-\d{2}|VT-0[1-8])$/';
foreach ($classes as $class) {
    if (!class_exists($class)) {
        continue;
    }
    $reflection = new ReflectionClass($class);
    $classGroups = [];
    foreach ($reflection->getAttributes(PHPUnit\Framework\Attributes\Group::class) as $attribute) {
        $classGroups[] = (string) $attribute->getArguments()[0];
    }
    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test') || $method->getDeclaringClass()->getName() !== $class) {
            continue;
        }
        $groups = $classGroups;
        foreach ($method->getAttributes(PHPUnit\Framework\Attributes\Group::class) as $attribute) {
            $groups[] = (string) $attribute->getArguments()[0];
        }
        $codes = $groups;
        if (preg_match_all('/(Nfr|Fr|Br|Ac|Cs|Uc|T)(\d{2})(?!\d)/', $method->getName(), $m, PREG_SET_ORDER)) {
            foreach ($m as [, $prefix, $number]) {
                $codes[] = strtoupper($prefix) . '-' . $number;
            }
        }
        $codes = array_values(array_unique(array_filter($codes, static fn (string $c): bool => preg_match($codePattern, $c) === 1)));
        $tests[$reflection->getShortName() . '::' . $method->getName()] = [
            'codes' => $codes,
            'mysql' => in_array('mysql', $groups, true),
        ];
    }
}
ksort($tests);

// ------------------------------------------------------------------ gerekçeler (tests/izlenebilirlik/gerekce-*.php)
/** @var array<string, string> $rationales kod => "Neden bu testler?" metni; dosya yoksa boş kalır */
$rationales = [];
$rationaleFiles = glob($root . '/tests/izlenebilirlik/gerekce-*.php') ?: [];
sort($rationaleFiles);
foreach ($rationaleFiles as $rationaleFile) {
    $part = require $rationaleFile;
    if (!is_array($part)) {
        fwrite(STDERR, 'Uyarı: ' . basename($rationaleFile) . " dizi döndürmüyor, atlandı.\n");
        continue;
    }
    foreach ($part as $code => $text) {
        if (is_string($code) && is_string($text) && trim($text) !== '') {
            $rationales[$code] = trim($text);
        }
    }
}
/** Markdown tablo hücresi için: | ve satır sonları kaçışlanır. */
$cellText = static fn (string $text): string => str_replace(['|', "\r\n", "\r", "\n"], ['\\|', '<br>', '<br>', '<br>'], $text);

// ------------------------------------------------------------------ 3) junit sonuçları
/** @return array<string, string> "Sınıf::metot" => 'ok'|'kaldi'|'atlandi' */
$parseJunit = static function (string $path): array {
    $statuses = [];
    $xml = is_file($path) ? simplexml_load_file($path) : false;
    foreach ($xml !== false ? $xml->xpath('//testcase') ?: [] : [] as $case) {
        $classParts = explode('\\', (string) $case['class']);
        $name = preg_replace('/ with data set .*$/', '', (string) $case['name']) ?? '';
        $status = isset($case->failure) || isset($case->error) ? 'kaldi' : (isset($case->skipped) ? 'atlandi' : 'ok');
        $statuses[end($classParts) . '::' . $name][] = $status;
    }
    $results = [];
    foreach ($statuses as $test => $list) {
        $results[$test] = in_array('kaldi', $list, true) ? 'kaldi' : (in_array('ok', $list, true) ? 'ok' : 'atlandi');
    }

    return $results;
};
$mysql = $parseJunit($mysqlPath);
$json = $jsonPath !== '' ? $parseJunit($jsonPath) : [];

$label = static fn (?string $status): string => match ($status) {
    'ok' => '✓ geçti',
    'kaldi' => '✗ KALDI',
    'atlandi' => 'atlandı',
    default => 'sonuç yok',
};
$cell = static fn (string $t): string => '`' . $t . '`';

/**
 * @param list<string> $names
 * @param array<string, string> $results
 * @return array{ran: int, ok: int, failed: int, skipped: int, none: int}
 */
$count = static function (array $names, array $results): array {
    $c = ['ran' => 0, 'ok' => 0, 'failed' => 0, 'skipped' => 0, 'none' => 0];
    foreach ($names as $name) {
        $status = $results[$name] ?? null;
        if ($status === 'ok') {
            $c['ran']++;
            $c['ok']++;
        } elseif ($status === 'kaldi') {
            $c['ran']++;
            $c['failed']++;
        } elseif ($status === 'atlandi') {
            $c['skipped']++;
        } else {
            $c['none']++;
        }
    }

    return $c;
};

// ------------------------------------------------------------------ 4) belge
$stamp = (new DateTimeImmutable('@' . (int) filemtime($mysqlPath)))->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('d.m.Y H:i');
$lines = [];
$lines[] = '# İzlenebilirlik: MySQL Veri Tabanı (VT-01..VT-08) → Test';
$lines[] = '';
$lines[] = '> Bu dosya `php bin/izlenebilirlik-mysql.php` ile **otomatik üretilir**; elle düzenlemeyin.'
    . ' Yeniden üretmek için (MySQL açıkken): `composer test:mysql:izlenebilirlik`.';
$lines[] = '> Gerekçeler tests/izlenebilirlik/gerekce-*.php dosyalarından gelir ("Neden bu testler?" sütunu).';
$lines[] = '> Sonuç sütunundaki `a/b` değerinde `b`, bağlı testlerin çalıştırma sayısıdır (veri setli her satır ayrı sayılır); bu yüzden test metodu sayısından büyük olabilir.';
$lines[] = '> Gerekçe metni, kodun "Testler" sütununda listelenmeyen ama konuyu tamamlayan testleri de anabilir;'
    . ' bunlar ilgili koda `#[Group]` ile bağlı değildir. Testi olmayan kodlarda gerekçe nedenini açıklar.';
$lines[] = '> Kaynaklar: testlerdeki `#[Group(\'VT-01\')]`, `#[Group(\'mysql\')]` ve SRS kodu öznitelikleri; MySQL junit sonucu'
    . ($json !== [] ? ' ve JSON deposu junit sonucu' : '') . '. Bir şartın testlerini çalıştırmak için:'
    . ' `EVOTEL_TEST_STORAGE=mysql vendor/bin/phpunit --group VT-07`.';
$lines[] = '';
$lines[] = 'Üretilme (MySQL junit dosyasının zamanı): ' . $stamp . '.';
if ($version !== '') {
    $lines[] = 'Sunucu / bağlantı: ' . $version . '.';
} else {
    $lines[] = 'Sunucu / bağlantı: junit dosyası sunucu bilgisi taşımaz; `--surum="MySQL x.y, host:port, root, utf8mb4, InnoDB"` ile eklenebilir.';
}
$lines[] = '';

// (A) ders şartı → test
$lines[] = '## A. Ders şartı → test (MySQL sonucu)';
$lines[] = '';
$lines[] = '| Kod | Şart | Testler | Sonuç | Neden bu testler? |';
$lines[] = '| --- | --- | --- | --- | --- |';
$courseSummary = [];
foreach ($courseCodes as $code => $description) {
    $names = array_keys(array_filter($tests, static fn (array $t): bool => in_array($code, $t['codes'], true)));
    $c = $count($names, $mysql);
    $courseSummary[$code] = $c;
    if ($names === []) {
        $lines[] = sprintf('| **%s** | %s | **TEST YOK** | — | — |', $code, $description);
        continue;
    }
    $rows = array_map(static fn (string $n): string => $cell($n) . ' ' . $label($mysql[$n] ?? null), $names);
    $lines[] = sprintf(
        '| **%s** | %s | %s | %d test: %d geçti, %d kaldı, %d atlandı%s | %s |',
        $code,
        $description,
        implode('<br>', $rows),
        count($names),
        $c['ok'],
        $c['failed'],
        $c['skipped'],
        $c['none'] > 0 ? ', ' . $c['none'] . ' sonuç yok' : '',
        $cellText($rationales[$code] ?? '—')
    );
}
$lines[] = '';

// (B) yalnızca MySQL'de koşan testler
$mysqlOnly = array_keys(array_filter($tests, static fn (array $t): bool => $t['mysql']));
$lines[] = '## B. Yalnızca MySQL\'de koşan testler (grup: mysql)';
$lines[] = '';
if ($mysqlOnly === []) {
    $lines[] = '`mysql` grubunda test bulunamadı.';
} else {
    $lines[] = '| Test | Kodlar | MySQL |';
    $lines[] = '| --- | --- | --- |';
    foreach ($mysqlOnly as $name) {
        $lines[] = sprintf('| %s | %s | %s |', $cell($name), implode(', ', $tests[$name]['codes']) ?: '—', $label($mysql[$name] ?? null));
    }
    $c = $count($mysqlOnly, $mysql);
    $lines[] = '';
    $lines[] = sprintf('Toplam %d test: %d geçti, %d kaldı, %d atlandı.', count($mysqlOnly), $c['ok'], $c['failed'], $c['skipped']);
}
$lines[] = '';

// (C) SRS kodları
$lines[] = '## C. SRS kodları → MySQL sonucu';
$lines[] = '';
$lines[] = 'Yalnızca en az bir testi bulunan kodlar listelenir. "Koşan" = geçti + kaldı (atlananlar sayılmaz).';
$lines[] = '';
$header = '| Kod | Gereksinim | MySQL koşan | MySQL geçen |';
$rule = '| --- | --- | ---: | ---: |';
if ($json !== []) {
    $header .= ' JSON koşan | JSON geçen |';
    $rule .= ' ---: | ---: |';
}
$lines[] = $header;
$lines[] = $rule;
$srsListed = 0;
foreach ($requirements as $code => $text) {
    $names = array_keys(array_filter($tests, static fn (array $t): bool => in_array($code, $t['codes'], true)));
    if ($names === []) {
        continue;
    }
    $srsListed++;
    $c = $count($names, $mysql);
    $row = sprintf('| **%s** | %s | %d | %d |', $code, str_replace('|', '/', $text), $c['ran'], $c['ok']);
    if ($json !== []) {
        $j = $count($names, $json);
        $row .= sprintf(' %d | %d |', $j['ran'], $j['ok']);
    }
    $lines[] = $row;
}
$lines[] = '';
$lines[] = sprintf('Testi olan SRS kodu: %d / %d.', $srsListed, count($requirements));
$lines[] = '';

// (D) özet
$all = $count(array_keys($tests), $mysql);
$lines[] = '## D. Özet (MySQL)';
$lines[] = '';
$lines[] = '| Ölçüt | Sayı |';
$lines[] = '| --- | ---: |';
$lines[] = '| Kaynak kodda test metodu | ' . count($tests) . ' |';
$lines[] = '| Test metodu (MySQL junit; veri sağlayıcılı durumlar tek metotta birleşir, PHPUnit sayısı daha yüksektir) | ' . count($mysql) . ' |';
$lines[] = '| Geçen | ' . count(array_filter($mysql, static fn (string $s): bool => $s === 'ok')) . ' |';
$lines[] = '| Kalan | ' . count(array_filter($mysql, static fn (string $s): bool => $s === 'kaldi')) . ' |';
$lines[] = '| Atlanan | ' . count(array_filter($mysql, static fn (string $s): bool => $s === 'atlandi')) . ' |';
$lines[] = '| Kaynakta olup junit\'te olmayan | ' . $all['none'] . ' |';
$covered = count(array_filter($courseSummary, static fn (array $c): bool => $c['ran'] + $c['skipped'] > 0));
$lines[] = '| Testi olan VT kodu | ' . $covered . ' / ' . count($courseCodes) . ' |';
if ($json !== []) {
    $lines[] = '| JSON deposunda atlanan (karşılaştırma) | ' . count(array_filter($json, static fn (string $s): bool => $s === 'atlandi')) . ' |';
}
$lines[] = '';

$noRationale = array_values(array_filter(
    array_keys($courseCodes),
    static fn (string $c): bool => !isset($rationales[$c]) && array_filter($tests, static fn (array $t): bool => in_array($c, $t['codes'], true)) !== []
));
$lines[] = '## Gerekçesi yazılmamış kodlar';
$lines[] = '';
$lines[] = $noRationale === [] ? 'yok' : implode(', ', $noRationale) . '.';
$lines[] = '';
if ($noRationale !== []) {
    fwrite(STDERR, 'Uyarı: testi olup gerekçesi yazılmamış VT kodları: ' . implode(', ', $noRationale) . "\n");
}

file_put_contents($output, implode("\n", $lines));
printf(
    "%s üretildi: %d test (MySQL: %d geçti, %d kaldı, %d atlandı), %d/%d VT kodunda test var.\n",
    str_replace('\\', '/', $output),
    count($mysql),
    count(array_filter($mysql, static fn (string $s): bool => $s === 'ok')),
    count(array_filter($mysql, static fn (string $s): bool => $s === 'kaldi')),
    count(array_filter($mysql, static fn (string $s): bool => $s === 'atlandi')),
    $covered,
    count($courseCodes)
);
