<?php

declare(strict_types=1);

/*
 * Uygulama ayarları. Süre, limit ve oran gibi sayısal kararlar tek yerde
 * tutulur (SRS 11.4, risk R12). Değer değişirse yalnızca bu dosya değişir.
 * Bilgisayara özel veya gizli değerler (ör. SMTP uygulama şifresi) config/yerel.php
 * dosyasına yazılır; o dosya git'e girmez (örnek: config/yerel.ornek.php).
 */

$kok = dirname(__DIR__);
$ortam = static fn (string $ad, string $varsayilan): string => is_string(getenv($ad)) && getenv($ad) !== '' ? (string) getenv($ad) : $varsayilan;

$ayarlar = [
    'app_name' => 'EvOtel',
    'timezone' => 'Europe/Istanbul',          // NFR-17: tüm zaman kararları sunucu saatiyle

    // Veri deposu: 'mysql' (varsayılan; final aşaması, PDO + MySQL; önce "composer migrate" gerekir)
    // veya 'json' (Aşama 2; veriler storage/data altındaki JSON dosyalarında). EVOTEL_STORAGE=json ile seçilir.
    'storage' => $ortam('EVOTEL_STORAGE', 'mysql'),
    'db' => [
        'host' => $ortam('EVOTEL_DB_HOST', '127.0.0.1'),
        'port' => (int) $ortam('EVOTEL_DB_PORT', '3306'),
        'name' => $ortam('EVOTEL_DB_NAME', 'evotel'),
        'user' => $ortam('EVOTEL_DB_USER', 'root'),
        'password' => $ortam('EVOTEL_DB_PASSWORD', ''),
    ],

    'data_dir' => $kok . '/storage/data',      // Aşama 2: JSON tablo dosyaları
    'backup_dir' => $kok . '/storage/backups', // NFR-09: günlük yedekler (son 7)
    'migrations_dir' => $kok . '/database/migrations',
    'upload_dir' => $kok . '/storage/uploads', // FR-46: web kökünün dışında
    'log_file' => $kok . '/storage/logs/app.log',
    // NFR-10 / OWASP A09: boyut bazlı döndürme (app.log → app.log.1 … .N, en eskisi silinir) ve olay uyarısı
    // (son N dakikadaki HATA sayısı eşiği aşarsa yöneticilere tek bildirim; bin/gorev.php).
    'log_max_bytes' => 5 * 1024 * 1024,
    'log_max_files' => 5,
    'log_uyari_pencere_dk' => 15,
    'log_uyari_esik' => 10,
    'mail_dir' => $kok . '/storage/mail',      // simüle e-posta kutusu (parola sıfırlama)
    'views_dir' => $kok . '/views',

    // Parola sıfırlama bağlantısının mutlak adresi (Host başlığına güvenilmez: reset poisoning). Canlıda gerçek adres yazılır.
    'app_url' => $ortam('EVOTEL_APP_URL', 'http://localhost:8000'),

    // FR-04 e-postası: 'dosya' (varsayılan; ileti storage/mail klasörüne yazılır, gerçek adrese gitmez)
    // veya 'smtp' (gerçek gönderim, ör. Gmail uygulama şifresiyle). SMTP değerleri config/yerel.php'ye yazılır.
    'mail_driver' => $ortam('EVOTEL_MAIL', 'dosya'),
    'mail_from' => $ortam('EVOTEL_MAIL_FROM', ''),          // boşsa SMTP kullanıcı adı
    'mail_from_name' => 'EvOtel',
    'smtp' => [
        'host' => $ortam('EVOTEL_SMTP_HOST', ''),
        'port' => (int) $ortam('EVOTEL_SMTP_PORT', '587'),
        'secure' => $ortam('EVOTEL_SMTP_SECURE', 'tls'),   // tls (STARTTLS, 587) · ssl (465) · yok
        'user' => $ortam('EVOTEL_SMTP_USER', ''),
        'password' => $ortam('EVOTEL_SMTP_PASSWORD', ''),
    ],
    // Geliştirme: simüle e-postalar /posta-kutusu sayfasında görünür (yalnızca bu bilgisayardan açılır).
    // Gerçek bir sunucuda EVOTEL_POSTA_KUTUSU=0 ile kapatılmalıdır.
    'mail_inbox' => $ortam('EVOTEL_POSTA_KUTUSU', '1') === '1',

    // Oturum çerezi SameSite=Lax (Strict değil): e-postadaki sıfırlama bağlantısı ve dış bağlantıyla gelişte oturum kaybolmaz
    'session_samesite' => 'Lax',
    'session_timeout_minutes' => 60,          // bonus: oturum zaman aşımı (sayfanın altındaki sayaç)
    'hold_minutes_instant' => 10,             // BR-15: anında mod bekletme
    'hold_hours_approval' => 24,              // BR-15: onaylı mod bekletme
    'max_nights' => 30,                       // BR-14
    'max_days_ahead' => 365,                  // BR-14
    'alternative_count' => 3,                 // FR-36
    'alternative_search_days' => 60,          // FR-36: alternatif tarih aramasında girişin iki yanındaki en çok gün
    'photo_max_per_property' => 12,           // FR-21: ilan başına en çok resim
    // FR-22 (genişletme): takvim istisnalarının CSV ile toplu içe aktarılması
    'csv_max_rows' => 1000,                   // veri satırı üst sınırı (başlık hariç)
    'csv_max_bytes' => 524288,                // dosya boyutu üst sınırı (512 KB)
    'csv_max_errors' => 20,                   // ekranda gösterilen en çok hata satırı sayısı
    // FR-43: fiyat kuralı doğrulama sınırları (yüzdeler baz puan: 100 = %1)
    'fiyat_sezon_en_az_bp' => -9000,          // sezon farkı alt sınırı (%-90)
    'fiyat_yuzde_en_cok_bp' => 30000,         // sezon / hafta sonu farkı üst sınırı (%300)
    'fiyat_oncelik_en_az' => 1,
    'fiyat_oncelik_en_cok' => 100,
    'fiyat_uzun_gece_en_az' => 2,             // uzun konaklama asgari gece alt sınırı
    'fiyat_uzun_gece_en_cok' => 30,
    'fiyat_indirim_en_cok_bp' => 9000,        // uzun konaklama indirimi üst sınırı (%90)
    'fiyat_ucret_yuzde_en_cok_bp' => 10000,   // vergi / ek ücret yüzdesi üst sınırı (%100)
    'lock_timeout_seconds' => 5.0,            // NFR-13: kilit bekleme en çok 5 sn
    'lock_retries' => 2,                      // SRS 4.5: en çok 2 yeniden deneme
    'login_max_attempts' => 5,                // NFR-15
    'login_lock_minutes' => 15,               // NFR-15
    // NFR-15 / OWASP A04-A07: IP bazlı sabit pencere hız sınırı, kova => [en çok istek, pencere (sn)].
    // Girişteki e-posta kilidine ek bir katmandır; aşılınca 429 + Retry-After. Sayaçlar storage/ratelimit altında (IP SHA-256 özetiyle).
    'hiz_siniri' => [
        'giris' => [20, 900],                 // POST /giris: 15 dk'da 20 deneme
        'kayit' => [5, 3600],                 // POST /kayit: saatte 5 kayıt
        'sifre_sifirlama' => [5, 3600],       // POST /parola-sifirla: saatte 5 talep
        'rezervasyon' => [30, 3600],          // POST /rezervasyon: saatte 30 oluşturma
    ],
    'rate_limit_dir' => $kok . '/storage/ratelimit',
    'hiz_siniri_kova_tavan' => 10000,         // kova başına en çok kayıt; aşılırsa en erken bitecekler atılır (yük artırma savunması)
    'password_reset_minutes' => 60,           // FR-04
    'upload_max_bytes' => 2 * 1024 * 1024,    // NFR-19: en çok 2 MB
    'per_page' => 6,                          // bonus: sayfalama
    // Raporlar (FR-30): dönem en çok 731 gün (2 yıl); ReportService ve AnalyticsService aynı sınırı kullanır.
    'report_max_days' => 731,
    // Yönetici analizi: ilan iptal/ret oranına girmek için en az rezervasyon, listelerde ilk N kayıt, trend ay sayısı.
    'analiz_min_rezervasyon' => 3,
    'analiz_ilk_n' => 10,
    'analiz_trend_ay' => 12,
    // composer migrate:fresh / seed tam hacimde ~27 bin rezervasyon üretir; PHP varsayılanı 128M yetmez.
    'seed_memory_limit' => '1G',
    // Örnek veri hacmi (composer seed / migrate:fresh): el yapımı demo verisinin üstüne sabit tohumlu
    // sentetik ilan, müşteri ve ilan sahibi üretilir; yalnızca MySQL deposunda (JSON deposu el yapımı demo
    // verisiyle kalır). 0 = yalnızca el yapımı demo verisi (testlerin varsayılanı).
    'demo_ek_ilan' => 80,
    'demo_ek_musteri' => 600,
    'demo_ek_ilan_sahibi' => 40,
    // Sentetik rezervasyon aralığı: bugünden geriye ve ileriye gün sayısı (yaklaşık 3 yıllık geçmiş).
    // Hacim gün sayısıyla orantılıdır; ornek-veri.sql boyutu ve migrate:fresh süresi buna bağlıdır.
    'demo_gecmis_gun' => 1095,
    'demo_gelecek_gun' => 180,
];

// Yerel ayarlar (git'e girmez) varsa üzerine yazılır.
$yerel = __DIR__ . '/yerel.php';
if (is_file($yerel)) {
    $yukle = static fn (string $dosya): mixed => require $dosya;
    $ayarlar = array_replace_recursive($ayarlar, (array) $yukle($yerel));
}

return $ayarlar;
