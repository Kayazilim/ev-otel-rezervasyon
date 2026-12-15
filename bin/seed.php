<?php

declare(strict_types=1);

/*
 * Örnek veri yükleyici: php bin/seed.php --force
 * Tarihler bugüne göre üretilir; sunumdan önce yeniden çalıştırılması önerilir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/app.php';
$container = App\Core\Container::fromConfig($config);

/**
 * Örnek veri yüklemesi (~28 bin rezervasyon) php.ini'deki 128M sınırına sığmayabilir; yalnızca yükleme yolunda
 * sınır ayarlardan (config/app.php 'seed_memory_limit') yükseltilir. Mevcut sınır zaten yüksekse veya sınırsızsa (-1) dokunulmaz.
 */
$raiseMemoryLimit = static function (string $wanted): void {
    $toBytes = static function (string $v): int {
        $v = trim($v);
        $n = (int) $v;
        return match (strtoupper(substr($v, -1))) {
            'G' => $n * 1024 ** 3,
            'M' => $n * 1024 ** 2,
            'K' => $n * 1024,
            default => $n,
        };
    };
    $current = (string) ini_get('memory_limit');
    if ($current !== '-1' && $toBytes($wanted) > $toBytes($current)) {
        ini_set('memory_limit', $wanted);
    }
};

$force = in_array('--force', $argv, true);
try {
    if ($container->settings->usesMySql()) {
        $db = $container->mysqlDatabase();
        if (!$db->hasTable('users')) {
            fwrite(STDERR, "MySQL tabloları bulunamadı. Önce şemayı kurun: composer migrate (php bin/migrate.php)\n");
            exit(1);
        }
    }
    if (!$force && !$container->needsDemoData()) {
        fwrite(STDERR, "Veri zaten var. Silip yeniden yüklemek için: php bin/seed.php --force\n");
        exit(1);
    }
} catch (App\Exception\StorageUnavailableException $e) {
    fwrite(STDERR, 'Veri deposuna ulaşılamadı: ' . $e->getMessage() . "\n");
    exit(1);
}

// Eski yüklemeler yeni veride hiçbir kayda bağlı olmayacağı için temizlenir. Örnek veri fotoğraf
// üretmez (ders kuralı: resim, ikon veya çizim dosyası hazırlanmaz); fotoğrafı ilan sahibi yükler.
foreach (glob($container->settings->uploadDir . '/*') ?: [] as $file) {
    if (preg_match('/\.(jpe?g|png|webp)$/i', $file) === 1) {
        @unlink($file);
    }
}

$raiseMemoryLimit($container->settings->seedMemoryLimit);
echo App\Seed\DemoSeeder::volumeNote($container->settings) . "\n";
$summary = (new App\Seed\DemoSeeder($container))->run();

echo "Örnek veri yüklendi:\n";
foreach ($summary as $label => $count) {
    echo '  ' . $label . str_repeat(' ', max(1, 14 - mb_strlen($label))) . $count . "\n";
}
echo "Demo hesapları ve parolası README.md dosyasında.\n";
