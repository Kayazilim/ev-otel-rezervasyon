<?php

declare(strict_types=1);

/*
 * Zamanlanmış görev (SRS 2.1, FR-34, FR-40). Dakikada bir çalıştırılır:
 *   php bin/gorev.php
 * Windows Görev Zamanlayıcı veya Linux cron ile tetiklenebilir (README'ye bakın).
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/app.php';
$container = App\Core\Container::fromConfig($config);

try {
    $result = $container->scheduledTaskService()->run();
} catch (App\Exception\StorageUnavailableException $e) {
    fwrite(STDERR, 'Veri deposuna ulaşılamadı: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

printf(
    "[%s] Süresi dolan bekletme: %d, tamamlanan konaklama: %d\n",
    $container->clock->now()->format('Y-m-d H:i:s'),
    $result['expired'],
    $result['completed']
);

// NFR-10 / OWASP A09: son dakikalardaki HATA sayısı eşiği aşarsa yöneticilere tek bildirim
try {
    $notified = $container->logAlertService()->check();
    if ($notified > 0) {
        echo 'Günlük hata uyarısı gönderildi (yönetici: ' . $notified . ')' . PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Günlük uyarısı denetlenemedi: ' . $e->getMessage() . PHP_EOL);
}

// NFR-15: istek gelmeyen kovalarda da süresi dolan IP özetleri silinir
try {
    $container->rateLimitStore()->purge($container->clock->now()->getTimestamp());
} catch (Throwable $e) {
    fwrite(STDERR, 'Hız sınırı sayaçları temizlenemedi: ' . $e->getMessage() . PHP_EOL);
}

// NFR-09: günde en az bir yedek (o gün yedek alınmamışsa alınır; son 7 yedek saklanır)
try {
    $backup = $container->backupService()->createDailyIfMissing();
    if ($backup !== null) {
        echo 'Günlük yedek alındı: storage/backups/' . $backup . PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Günlük yedek alınamadı: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
