# EvOtel · Otel / Kiralık Ev Rezervasyon Sistemi

Gümüşhane Üniversitesi · Yazılım Mühendisliği · PHP Programlama dersi projesi (Proje 12, zorluk 4/5).

| Rol | Üye |
| --- | --- |
| Proje Yöneticisi | Kaan Şahin (2407231037) |
| Mimar | Utku Camuzcu (2407231044) |
| Veritabanı ve Test Sorumlusu | İrem Ablak (2407231080) |
| Arayüz ve Dokümantasyon Sorumlusu | Onur Akbalık (2407231014) |

Tesis sahibi oda veya ev ilanı açar ve fiyat kurallarını tanımlar. Misafir tarih aralığına göre müsait yerleri arar, rezervasyon yapar ve iptal eder. Yönetici doluluk ve gelir raporunu görür.

**Çekirdek problem:** tarih aralığı çakışması (10'unda çıkan misafirin yerine aynı gün başka misafir girebilir), sezonluk dinamik fiyat, iptal politikası ve iade hesabı, çift rezervasyonun önlenmesi.

## Aşama durumu

| Aşama | İçerik | Durum |
| --- | --- | --- |
| 1. Projelendirme | [SRS](docs/srs.md), [tasarım belgesi](docs/tasarim.md) | Tamamlandı |
| 2. Veritabanısız geliştirme (vize) | Tüm işlevler; veriler `storage/data` altındaki **JSON dosyalarında** | Tamamlandı; `EVOTEL_STORAGE=json` ile hâlâ seçilebilir |
| 3. Veritabanı (final) | Aynı Repository arayüzlerinin PDO + MySQL uygulaması, birleşik şema (`database/schema.sql`), örnek veri (`database/ornek-veri.sql`), JOIN'li rapor, transaction + satır kilidi, indeks gerekçesi ([veritabani.md](docs/veritabani.md)); görünüm, saklı yordam, tetikleyici ve olay, yönetici analiz sorguları (pencere fonksiyonları) ve 27 bini aşkın rezervasyonluk örnek veri | **Etkin depo** (varsayılan: MySQL) |

GitHub'da her SRS gereksinimi bir issue'dur; aşamalar milestone olarak, iş akışı Projects panosunda (Yapılacak / Yapılıyor / Bitti) izlenir: [milestone'lar](https://github.com/Kayazilim/ev-otel-rezervasyon/milestones) · [issue'lar](https://github.com/Kayazilim/ev-otel-rezervasyon/issues) · [Projects panosu](https://github.com/users/Kayazilim/projects/1). Pano private'tır; ekip üyeleri erişimi depo sahibinden ister.

## Kurulum (MySQL, varsayılan)

### Gereksinimler

| Gereksinim | Sürüm | Not |
| --- | --- | --- |
| PHP | 8.2 veya üzeri (`composer.json`: `>=8.2`); denenen: 8.3.28 | Eklentiler: `pdo_mysql`, `fileinfo`, `mbstring`, `json`. Xdebug yalnızca `composer kapsam` için isteğe bağlıdır. |
| Composer | 2.x; denenen: 2.10.3 | **Uygulamayı çalıştırmak için gerekmez.** `vendor/` yoksa `src/bootstrap.php` yedek yükleyici `src/autoload.php` dosyasına düşer. Yalnızca PHPUnit, PHPStan ve PHPCS (test, analiz, stil) için kurulur. |
| MySQL | 8.0 veya üzeri; denenen: 8.4.7 (WAMP) | Varsayılan veri deposu. |
| Git | Güncel sürüm | Depoyu indirmek için. |
| Node / npm | Gerekmez | Bootstrap 5.3.3 `public/assets` içinde yereldir; CDN yok. |

Varsayılan bağlantı: `127.0.0.1:3306`, kullanıcı `root`, parola boş, veritabanı `evotel`. Komutlar Windows (PowerShell veya Git Bash), macOS ve Linux'ta aynıdır.

Kurulum sırası özeti: teslim paketini açma (0) → MySQL'i başlatma (1) → `composer install` (3) → şema `001 → 006` migration'ları (`database/schema.sql` bunların birleşimidir) → örnek veri (5) → `composer serve` (6) → doğrulama listesi.

0. Teslim paketini (.zip) açma veya depoyu indirme. Teslim paketi `.zip` ise dosyaya sağ tıklayıp "Tümünü ayıkla" (veya `unzip`) ile `ev-otel-rezervasyon` adlı bir klasöre çıkarın (WAMP'ta örneğin `C:\wamp64\www\ev-otel-rezervasyon`); klasörün içinde doğrudan `README.md` ve `composer.json` görünmelidir (iç içe ikinci bir klasör kalmamalı). Sonra terminalde o klasöre girin: `cd C:\wamp64\www\ev-otel-rezervasyon` (adım 2'deki `git clone` ile indirmek de eşdeğer bir alternatiftir; `.zip` açtıysanız adım 2'yi atlayın).

1. MySQL'i başlatın: WAMP'ta MySQL'i çalıştırın (WAMP simgesi yeşil olmalı) veya kendi MySQL 8 sunucunuzu başlatın.

2. Depoyu indirin ve klasörüne girin (adım 0'daki `.zip` ile açtıysanız atlayın):

```bash
git clone https://github.com/utkucamuzcu07/ev-otel-rezervasyon.git
cd ev-otel-rezervasyon
```

3. Bağımlılıkları kurun (isteğe bağlı: yalnızca testler ve kod kalitesi araçları için; uygulama çalışırken framework kullanılmaz). **Composer'sız çalışma:** `vendor/` klasörü yoksa uygulama ve `bin/*.php` betikleri `src/autoload.php` ile açılır; bu adımı atlayıp 5. adımda `composer migrate:fresh` yerine `php bin/migrate.php --fresh --seed`, 6. adımda `composer serve` yerine `php -S localhost:8000 -t public public/index.php` kullanın. `composer.json` içindeki `autoload.files` değişirse `src/autoload.php` elle güncellenir (`ComposerlessAutoloadTest` denetler).

```bash
composer install
```

4. Ayar dosyası (isteğe bağlı). WAMP'ta `root` kullanıcısı ve boş parola varsayılan olduğu için **gerekmez**. Başka bir MySQL parolası veya portu kullanıyorsanız örneği kopyalayıp doldurun:

```bash
cp config/yerel.ornek.php config/yerel.php
```

PowerShell'de: `Copy-Item config/yerel.ornek.php config/yerel.php`. Dosyadaki `db` bölümüne `host`, `port`, `name`, `user`, `password` yazılır. `config/yerel.php` git'e girmez; parola hiçbir zaman depoya yazılmaz. Dikkat: `config/app.php` bu dosyayı ortam değişkenlerinin **üstüne** yazar; yani `yerel.php` içindeki değer `EVOTEL_DB_*` değişkenlerini geçersiz kılar. Alternatif olarak yalnızca ortam değişkenleri kullanılabilir (varsayılanlar parantez içinde): `EVOTEL_DB_HOST` (127.0.0.1), `EVOTEL_DB_PORT` (3306), `EVOTEL_DB_NAME` (evotel), `EVOTEL_DB_USER` (root), `EVOTEL_DB_PASSWORD` (boş). Veritabanı testleri bu dosyayı okumaz (`EVOTEL_TEST_DB_*` ile `evotel_test` kullanır), `SettingsTest` ise dosyayı hesaba katarak ayarları doğrular. Aynı dosya SMTP (gerçek e-posta) ayarını da yorum içinde örnekler (bkz. "Parola sıfırlama ve e-posta"). Bir sunucuya kurulurken `app_url` ayarı (`config/yerel.php` içinde `'app_url' => 'https://...'` ya da ortam değişkeni `EVOTEL_APP_URL`; varsayılan `http://localhost:8000`) gerçek alan adıyla verilmelidir: parola sıfırlama e-postasındaki bağlantı bu adresten kurulur, istekteki `Host` başlığına güvenilmez.

5. Şemayı kurun ve örnek veriyi yükleyin. Ya komutla (veritabanı yoksa komut kendisi oluşturur):

```bash
composer migrate:fresh
```

Tam hacimli örnek veri üretildiği için bu komut yaklaşık 3,5 dakika sürer (206 sn ölçüldü); bitene kadar bekleyin. Bellek ayarı gerekmez: `bin/migrate.php` ve `bin/seed.php` `config/app.php` içindeki `seed_memory_limit` (1G) değerini kendileri uygular (varsayılan 128M ile de çalışır). Ya da phpMyAdmin'de (veritabanı seçmeden) İçe Aktar sekmesinden önce `database/schema.sql` (`evotel` veritabanını kendisi oluşturur; görünüm, yordam, tetikleyici ve olayları da kurar), sonra `database/ornek-veri.sql` dosyasını yükleyin (yaklaşık 32 MB, `mysql` istemcisiyle birkaç saniye; phpMyAdmin'de yükleme sınırı küçükse `upload_max_filesize` ve `post_max_size` değerlerini yükseltin veya komut satırını kullanın). Dosyalar `USE evotel` içerdiği için ad her zaman `evotel`'dir; başka bir ad için `composer migrate:fresh` ile birlikte `EVOTEL_DB_NAME` veya `config/yerel.php` kullanın. Yeniden yüklemek için önce `evotel` veritabanını silin. Komut satırı eşdeğeri (Git Bash, macOS, Linux; `mysql` PATH'te değilse WAMP'ta tam yolu `/c/wamp64/bin/mysql/mysql8.4.7/bin/mysql.exe`):

```bash
mysql -u root --default-character-set=utf8mb4 < database/schema.sql
mysql -u root --default-character-set=utf8mb4 < database/ornek-veri.sql
```

**phpMyAdmin ile adım adım:** (1) WAMP simgesi yeşil olsun; `http://localhost/phpmyadmin` adresini açın, kullanıcı `root`, parola boş. (2) Soldan veritabanı **seçmeden** üstteki **İçe Aktar** sekmesine girin ve `database/schema.sql` dosyasını yükleyin: `evotel` veritabanı kurulur (20 ER tablosu + migration kaydı için `schema_migrations`, yani 21 tablo; 3 görünüm, 1 saklı yordam, 3 tetikleyici, 1 olay). (3) Aynı sekmeden `database/ornek-veri.sql` dosyasını yükleyin (yaklaşık 32 MB). (4) Dosya boyutu veya zaman aşımı hatası alırsanız WAMP simgesi → PHP → `php.ini` dosyasında `upload_max_filesize = 64M`, `post_max_size = 64M` ve `max_execution_time = 300` yapın, WAMP'ta Apache'yi yeniden başlatın (Tüm servisleri yeniden başlat) ve yüklemeyi yenileyin. Hâlâ olmuyorsa aşağıdaki tek satır `mysql` komutunu veya `composer migrate:fresh` kullanın. Sıra her zaman `schema.sql` → `ornek-veri.sql` olmalıdır.

**phpMyAdmin sınırına takılmadan (parçalı yükleme):** `database/ornek-veri.sql` yerine `database/ornek-veri-parcalar/` klasöründeki 18 parçayı (`ornek-veri-01.sql` … `ornek-veri-18.sql`, her biri en çok 1.894.481 bayt, yani phpMyAdmin'in 2 MB sınırının altında) önce `schema.sql`, sonra sırayla ve her birini ayrı ayrı İçe Aktar sekmesinden yükleyin; `php.ini` değiştirmeniz gerekmez. Bir parça zaman aşımı verirse `schema.sql`'den baştan başlayın. Ayrıntı: `database/ornek-veri-parcalar/BENIOKU.md`. `ornek-veri.sql` değişirse parçalar `composer ornek-veri:bol` (`php bin/ornek-veri-bol.php [--boyut=1900000]`) ile yeniden üretilir. Seçenekler: tek dosya (`ornek-veri.sql`, yukarıdaki `php.ini` artırımıyla), parçalar veya `mysql` komutu.

`composer migrate:fresh` veriyi kurulum gününe göre üretir; aynı gün kaç kez veya hangi saatte çalıştırılırsa çalıştırılsın sayılar ve senaryolar aynıdır (yalnızca zaman damgaları saatle kayar). `database/ornek-veri.sql` ise 15.12.2026'da alınmış sabit bir dökümdür; başka bir gün içe aktarılırsa beklemede ve devam eden senaryolar geçmişte kalabilir. Sunumdan önce `composer migrate:fresh` önerilir. (PowerShell'de `<` yönlendirmesi çalışmaz; orada `cmd /c "C:\wamp64\bin\mysql\mysql8.4.7\bin\mysql.exe -u root --default-character-set=utf8mb4 < database\schema.sql"` biçimini kullanın veya phpMyAdmin'i seçin.)

6. Uygulamayı başlatın:

```bash
composer serve
```

`composer serve` portu 8000'e sabittir. Port doluysa başka bir port ile başlatın: `php -S localhost:8001 -t public public/index.php` (adres `http://localhost:8001` olur). WAMP Apache ile de çalışır: proje `C:\wamp64\www\` altındaysa Apache ve MySQL yeşilken `http://localhost/<klasör-adı>/` adresini açın (`rewrite_module` açık olmalı; ayrıntı "WAMP ile" paragrafında).

7. Tarayıcıda `http://localhost:8000` adresini açın ve [Demo hesapları](#demo-hesapları) tablosundaki hesaplardan biriyle giriş yapın (ör. `yonetici@evotel.test`).

8. Testleri çalıştırın:

```bash
composer test        # JSON deposunda, MySQL gerekmez
composer test:mysql  # MySQL'de, evotel_test veritabanı
composer analiz      # PHPStan (seviye 6)
composer stil        # PHPCS (PSR-12)
```

`composer test:mysql` ayrı bir `evotel_test` veritabanı kullanır (`EVOTEL_TEST_DB_HOST/PORT/NAME/USER/PASSWORD`; varsayılan 127.0.0.1:3306, `root`, boş parola). Veritabanı testleri `config/yerel.php` dosyasını okumaz; bağlantıyı yalnızca bu `EVOTEL_TEST_DB_*` değişkenlerinden alıp `evotel_test` kullanır. `SettingsTest` ise `yerel.php` varsa onu da hesaba katarak ayarları doğrular. Farklı bir port için (bash): `EVOTEL_TEST_DB_PORT=3310 composer test:mysql`; PowerShell: `$env:EVOTEL_TEST_DB_PORT='3310'; composer test:mysql`. Veritabanı yoksa test altyapısı onu kendisi oluşturur; testler tabloları boşalttığı için adı `_test` ile bitmeyen veritabanında çalışmaz, `evotel` verinize dokunulmaz.

**Kurulum doğrulama kontrol listesi:**

1. `http://localhost:8000/` (veya WAMP adresi) ana sayfası açılıyor.
2. `/ara` sayfası ilan sonuçlarını getiriyor.
3. `yonetici@evotel.test` demo hesabıyla (parola [Demo hesapları](#demo-hesapları) bölümünde) giriş yapılıp `/yonetim/rapor` açılıyor.
4. Bir demo müşteriyle (ör. `ali@evotel.test`) giriş yapılabiliyor.
5. `composer test` hatasız geçiyor (413 test, 75 atlanan MySQL testi; JSON kipi).

MySQL çalışmıyorsa veya tablolar kurulmamışsa sayfada "Veri deposuna ulaşılamıyor" ve yapılacak işlem yazar. Şema ve indeks gerekçeleri: [docs/veritabani.md](docs/veritabani.md).

## Kurulum (JSON deposu, alternatif)

Veritabanı gerekmez; MySQL ve `pdo_mysql` olmadan da çalışır. Aşama 2'deki (vize) depodur ve `EVOTEL_STORAGE=json` ile seçilir. Depoyu indirip `composer install` çalıştırdıktan sonra (MySQL'i başlatmak ve `migrate:fresh` gerekmez):

1. Örnek veriyi yükleyin (`storage/data` altındaki JSON dosyaları bugünün tarihine göre üretilir):

```bash
EVOTEL_STORAGE=json composer seed
```

PowerShell'de: `$env:EVOTEL_STORAGE='json'; composer seed`.

2. Uygulamayı başlatın:

```bash
EVOTEL_STORAGE=json composer serve
```

PowerShell'de: `$env:EVOTEL_STORAGE='json'; composer serve`. WAMP/Apache'de değişken sanal konak yapılandırmasında `SetEnv EVOTEL_STORAGE json` ile verilebilir. `http://localhost:8000` adresini açıp aşağıdaki demo hesaplarıyla giriş yapabilirsiniz.

JSON deposunda `composer seed` örnek veriyi bugünün tarihine göre yeniden üretir; veri klasörü boşsa ilk istekte de otomatik yüklenir. Sunumdan önce `composer seed` çalıştırmanız önerilir.

**WAMP ile:** Proje `C:\wamp64\www\` altındaysa Apache'de `rewrite_module` açıkken `http://localhost/<klasör-adı>/` adresi kullanılabilir. Parola sıfırlama bağlantısının doğru çıkması için `EVOTEL_APP_URL=http://localhost` (veya `config/yerel.php` içinde `'app_url' => 'http://localhost'`) verin: yalnızca köken yazılır, klasör yolu otomatik eklenir (yol yazılırsa atılır). Kökteki `.htaccess` yalnızca `public/` klasörünü web'e açar; `storage/`, `src/`, `config/`, `database/` ve `vendor/` klasörlerine doğrudan erişilemez.

### Veritabanı komutları

`composer migrate` (`php bin/migrate.php`) veritabanını yoksa oluşturur ve `database/migrations/*.sql` dosyalarını sırayla bir kez uygular; `composer migrate:fresh` tabloları silip yeniden kurar ve örnek veriyi yükler. phpMyAdmin yolu için `database/schema.sql` (birleşik şema) ve `database/ornek-veri.sql` (örnek veri) kullanılır.

JSON'daki veriyi MySQL'e taşımak için: `EVOTEL_STORAGE=json php bin/yedek.php` ardından `php bin/yedek.php --geri-yukle=<dosya> --evet` ([yedekleme.md](docs/yedekleme.md)).

### Demo hesapları

Tüm demo hesaplarının parolası: `Demo1234!`. Bu parola ve hesaplar yalnızca yerel sahte demo verisidir (`src/Seed/DemoSeeder.php`), gerçek bir kişiye veya hesaba ait değildir (`@evotel.test` adresleri var olmayan alan adıdır).

| Rol | E-posta | Ne denenebilir |
| --- | --- | --- |
| Yönetici | `yonetici@evotel.test` | Kullanıcı kısıtlama, ilan kaldırma (gelecek rezervasyonlar iptal + %100 iade), şikâyet, yorum denetimi, rapor, denetim kaydı, tutarlılık denetimi |
| İlan sahibi | `ayse@evotel.test` | Karadeniz Otel, Uzungöl Dağ Evi (onaylı mod, bekleyen talep var), Gümüşhane Şehir Oteli |
| İlan sahibi | `mehmet@evotel.test`, `zeynep@evotel.test` | Diğer ilanlar |
| Müşteri | `ali@evotel.test`, `can@evotel.test`, `deniz@evotel.test`, `burak@evotel.test`, `selin@evotel.test` | Arama, rezervasyon, simüle ödeme, iptal ve iade, yorum, favori, şikâyet |
| Müşteri (yorumcular) | `elif@`, `emre@`, `merve@`, `okan@`, `gizem@`, `kerem@evotel.test` | Geçmiş konaklamaları ve yorumları olan hesaplar |

Örnek veri: 15 kullanıcı, 8 ilan, 16 oda/birim, 6 oda tipi, 54 rezervasyon (tamamlanan, devam eden, bekleyen, iptal, ret, süresi dolan), 43 yorum (her ilanda 4–7, yalnızca tamamlanmış konaklamalardan). Ayrıca takvim istisnaları, sezon/hafta sonu/uzun konaklama kuralları, KDV ve temizlik ücreti var.

**Büyük hacimli sentetik veri (yalnızca MySQL):** `composer migrate:fresh` / `composer seed` MySQL deposunda el yapımı verinin üstüne sabit tohumlu sentetik veri ekler: toplam 655 kullanıcı (611 müşteri, 43 ilan sahibi, 1 yönetici; 15'i kısıtlı), 88 ilan (31 şehir; 1'i yönetici tarafından kaldırılmış), 280 birim, 27.749 rezervasyon (her durumdan; girişleri 16.12.2023 – 12.06.2027, yani 3 yıllık geçmiş ve yaklaşık 180 gün ileri), 13.147 yorum, 28.196 ödeme kaydı (1.875'i başarısız deneme), 1.389 favori, 4.659 bildirim, 129 şikâyet, 75.354 denetim kaydı. İlanlar tarih içinde yavaş yavaş yayına girer ve rezervasyonlar mevsimsellik gösterir. Sentetik veri de aynı servislerle (fiyat, iade, durum makinesi) üretilir; tutarlılık denetimi 0 ihlal verir. Yükleme WAMP'ta yaklaşık 3,5 dakika sürer (`composer migrate:fresh` 206 sn ölçüldü). Hacim `config/app.php` içinde `demo_ek_ilan` (80), `demo_ek_musteri` (600), `demo_ek_ilan_sahibi` (40), `demo_gecmis_gun` (1095) ve `demo_gelecek_gun` (180) ayarlarıyla değişir (ek ilan, müşteri ve ilan sahibi 0 = yalnızca el yapımı veri); üretim belleği `seed_memory_limit` ile sınırlanır. JSON deposu (`EVOTEL_STORAGE=json`) yalnızca el yapımı demo verisiyle kalır; ilk web isteğiyle tetiklenen otomatik yükleme de yalnızca el yapımı veriyi yükler.

### Senaryo rehberi (örnek veride neyi nerede görürsünüz)

Aşağıdakiler `composer migrate:fresh` (veya `schema.sql` + `ornek-veri.sql`) sonrası MySQL'de hazır gelir. Örnek veri sabit tohumla üretilir: sayılar ve senaryolar aynı kalır, tarihler kurulum gününe göre kayar. `database/ornek-veri.sql` 15.12.2026'da alınmış sabit bir dökümdür; döküm alındığı gün komut yoluyla aynı veriyi verir. Başka bir gün içe aktarılırsa beklemede ve devam eden senaryolar geçmişte kalabilir; sunumdan önce `composer migrate:fresh` önerilir.

| İş akışı / senaryo | Hesap | Nerede |
| --- | --- | --- |
| Arama, filtre, sayfalama, müsaitlik takvimi, fiyat dökümü (sezon, hafta sonu, uzun konaklama indirimi, KDV, temizlik ücreti) | Oturumsuz veya herhangi bir hesap | `/ara`, ilan sayfası |
| Anında onaylı rezervasyon + simüle ödeme (başarılı/başarısız seçilebilir) | `ali@evotel.test` | Gümüşhane Şehir Oteli veya Karadeniz Otel → Rezervasyon yap |
| Onaylı modda bekleyen talep, ilan sahibinin onayı/reddi (24 saat bekletme) | `ayse@evotel.test` (Uzungöl Dağ Evi), `mehmet@evotel.test` (Sultanahmet Süit) | Panel → Rezervasyonlar |
| Devam eden konaklama (giriş dün) | `deniz@evotel.test` | Rezervasyonlarım → Karadeniz Otel 301 Süit |
| Müşteri iptali ve politika anlık görüntüsüne göre iade | `ali@evotel.test` | Rezervasyonlarım → Karadeniz Otel 201 (İptal Edildi) |
| Reddedilen talep (tam iade), süresi dolan bekletme | `can@evotel.test`, `deniz@evotel.test` | Rezervasyonlarım |
| Başarısız ödeme | Sentetik veri: süresi dolan taleplerin yarısında tek başarısız deneme; her 20. onaylı/tamamlanmış rezervasyonda önce başarısız, sonra başarılı ödeme | Veritabanında `payments.status = 'basarisiz'` (arayüz başarısız denemeleri listelemez; canlı denemek için önizleme ekranında "Başarısız" seçin) |
| Yorum (yalnızca tamamlanan konaklama), puan dağılımı | `elif@`, `emre@`, `merve@` … `@evotel.test` | İlan sayfası → Yorumlar |
| Yorum denetimi (gizlenen / incelemede yorumlar) | `yonetici@evotel.test` | Yönetim → Yorum denetimi; Denetim kaydı (`yorum_denetimi`) |
| Şikâyet akışı (Yeni → İnceleniyor → Çözüldü / Reddedildi, sahibine bildirim) | `ali@evotel.test` (yeni şikâyet), `yonetici@evotel.test` | Şikâyetlerim; Yönetim → Şikâyetler (129: 27 yeni, 26 inceleniyor, 51 çözüldü, 25 reddedildi) |
| Hesap kısıtlama (kısıtlı hesap giriş yapamaz) | `yonetici@evotel.test`; kısıtlı hesaplar ör. `cem.bozkurt@evotel.test` | Yönetim → Kullanıcılar (durum: kısıtlı, 15 hesap); Denetim kaydı (`hesap_durumu`) |
| İlan kaldırma: gelecek rezervasyonlar %100 iadeyle iptal, müşterilere ve sahibine bildirim | `yonetici@evotel.test` | Yönetim → İlanlar: Çankaya Loft Daire "kaldırıldı" (toplam 14 rezervasyon "Yönetici:" nedeniyle iptal) |
| Takvim istisnası (kapalı gün, özel fiyat) | `ayse@evotel.test` | Panel → Takvim / Fiyat (Karadeniz 103 bakımda; Uzungöl yılbaşı özel fiyat) |
| Taslak / pasif ilan, pasif oda | Sentetik ilan sahipleri | Yönetim → İlanlar (3 taslak, 4 pasif); pasif birimler |
| Favoriler, bildirimler | Müşteri hesapları | Favorilerim, 🔔 Bildirimler |
| Doluluk ve gelir raporu (JOIN'li sorgu), CSV | `ayse@evotel.test` (kendi ilanları), `yonetici@evotel.test` (tümü) | Panel → Doluluk ve gelir; Yönetim → Rapor |
| Yönetici analizleri: şehir performansı (`RANK`), aylık trend (`LAG`), iptal/ret oranı, müşteri segmenti (`NTILE`) | `yonetici@evotel.test` | Yönetim → Rapor (dönem seçilerek); SQL'ler `database/sorgular/analiz-*.sql` |
| Denetim kaydı ve çift rezervasyon tutarlılık denetimi | `yonetici@evotel.test` | Yönetim → Denetim kaydı; Yönetim paneli (0 sorun) |

Kapsam: her rol (müşteri 611, ilan sahibi 43, yönetici 1) ve şemadaki her durum değeri (rezervasyon, ilan, birim, ödeme, yorum, şikâyet, takvim, fiyat kuralı) en az bir kayıtla temsil edilir. Yalnızca ödeme "beklemede" durumu yoktur, çünkü uygulama o durumu hiç kullanmaz. `photos` (ders kuralı: görsel üretilmez), `login_attempts` ve `password_reset_tokens` (çalışma anında dolan güvenlik tabloları) boş gelir. Kapsamı denetleyen testler: `tests/Integration/SyntheticDataSeederTest.php` (`composer test:mysql`).

**Fotoğraflar:** ders kuralı gereği resim, ikon veya çizim dosyası hazırlanmaz; örnek veride ilanlar emoji yer tutucuyla görünür. Gerçek fotoğraflar ilan sahibi panelinden (İlanlarım → Fotoğraflar) yüklenir (FR-46). Örnek veri fotoğraf üretmez; çizim üreten kod depoda yoktur.

### CSV ile takvim toplu içe aktarma

İlan sahibi panelinde **Takvim** sayfasındaki "CSV ile toplu takvim güncelleme" bölümünden (`POST /panel/takvim/csv`, yalnızca ilan sahibi rolü, CSRF'li) birçok gecenin açık/kapalı durumu ve özel fiyatı tek dosyayla güncellenir (FR-22). Sütunlar: `birim` (birim kimliği), `tarih`, `durum`, `ozel_fiyat`. Ayırıcı virgül veya noktalı virgül otomatik seçilir; para `1234.50` veya `1.234,50` olabilir. **Örnek CSV indir** bağlantısı (`GET /panel/takvim/csv-ornek`) kendi birim kimliklerinizle dolu örnek verir. Sınırlar `config/app.php` içindedir: en çok 1000 satır (`csv_max_rows`), 512 KB (`csv_max_bytes`), en çok 20 hata gösterilir (`csv_max_errors`). Hepsi-ya-hiç: tek satır bile hatalıysa hiçbir değişiklik yapılmaz ve hatalar `N. satır: ...` biçiminde listelenir. Her satır tek tek takvim kurallarından geçer (sahiplik, geçmiş tarih, 365 gün, rezervasyonlu geceyi kapatma yasağı).

### Şikâyet akışı

Kullanıcı bir ilan veya rezervasyon için şikâyet gönderince (FR-27):

1. Şikâyet **Yeni** durumuyla yönetim ekibinin **Yönetim → Şikâyetler** kutusuna düşer ve her aktif yöneticiye bildirim gider.
2. Kullanıcı **Şikâyetlerim** (`/sikayetlerim`) sayfasına yönlendirilir; şikâyet numarasını ve durumunu orada izler.
3. Yönetici durumu (İnceleniyor, Çözüldü, Reddedildi) veya notu güncelleyince şikâyet sahibine bildirim gider.

### Parola sıfırlama ve e-posta

Parola sıfırlama bağlantısı (FR-04) 60 dakika geçerli ve tek kullanımlıktır. Bağlantı açıldığında süresi ve kullanılıp kullanılmadığı denetlenir; geçersizse form yerine nedeni ve "Yeni bağlantı iste" düğmesi gösterilir, geçerliyse formun üstünde geçerlilik sonu yazar. Güvenlik nedeniyle kayıtlı olmayan bir adres girildiğinde de aynı mesaj gösterilir; böylece hangi e-postaların kayıtlı olduğu dışarıdan öğrenilemez. Kendi adresinizle denemek için önce o adresle kayıt olun (`composer seed` verileri sıfırladığı için o kayıt da silinir).

| Kip | Ne olur | Nasıl açılır |
| --- | --- | --- |
| Simüle (varsayılan) | E-posta gerçek adrese gitmez. İleti `storage/mail/` klasörüne yazılır ve **Posta kutusu** sayfasında görünür: `http://localhost:8000/posta-kutusu` (bağlantısı giriş sayfasında ve alt bilgide). Sayfa yalnızca bu bilgisayardan açılır. | Ek ayar gerekmez. Bir sunucuya kurulursa `EVOTEL_POSTA_KUTUSU=0` ile kapatın. |
| Gerçek e-posta (SMTP) | İleti alıcının gelen kutusuna gider (ör. Gmail). | `config/yerel.ornek.php` dosyasını `config/yerel.php` adıyla kopyalayıp içindeki yorumlu SMTP bölümünü açın ve doldurun. Bu dosya git'e girmez. |

Gmail'de normal parolanız çalışmaz, uygulama şifresi gerekir: Google Hesabı → Güvenlik → 2 Adımlı Doğrulama'yı açın → **Uygulama şifreleri** bölümünden 16 karakterlik bir şifre oluşturup `config/yerel.php` içindeki `password` alanına yazın. Sonra önce bağlantıyı deneyin (ileti göndermez), ardından kendinize bir deneme iletisi gönderin:

```bash
php bin/eposta-dene.php --kontrol
```

```bash
php bin/eposta-dene.php adiniz@gmail.com
```

Gönderim başarısız olursa kullanıcıya "gönderildi" denmez: 503 hatası gösterilir ve ayrıntı `storage/logs/app.log` dosyasına yazılır.

### Hız sınırı ve günlük döndürme

- **Hız sınırı (NFR-15):** aynı IP'den `POST /giris` 15 dakikada 20, `/kayit` ve `/parola-sifirla` saatte 5, `/rezervasyon` saatte 30 kez gönderilebilir; aşılırsa 429 ve `Retry-After` döner. Sınırlar `config/app.php` içindeki `hiz_siniri` ayarındadır; sayaçlar `storage/ratelimit/` dosyalarında tutulur (git'e girmez, IP'nin yalnızca tuzlu HMAC-SHA256 özeti yazılır; takma adlıdır, IPv6 /64 önekine indirgenir). IP `REMOTE_ADDR`'dan okunur; ters vekil arkasında tüm istekler tek IP görünür. Giriş e-posta kilidi (5 hata → 15 dk) ayrıca sürer.
- **Günlük (NFR-10):** `storage/logs/app.log` 5 MB'a ulaşınca döndürülür (`app.log.1` … `app.log.5`); son 15 dakikada 10'dan fazla `HATA` kaydı olursa yöneticilere tek bildirim yazılır. Uyarı `php bin/gorev.php` içinden çalışır, yani görevin dakikada bir zamanlanmış olması gerekir. Ayarlar: `log_max_bytes`, `log_max_files`, `log_uyari_pencere_dk`, `log_uyari_esik`.

### Zamanlanmış görev ve günlük yedek

`bin/gorev.php` süresi dolan bekletmeleri **Süresi Doldu**, çıkış günü gelen onaylı rezervasyonları **Tamamlandı** yapar ve o gün yedek alınmamışsa **günlük yedeği** alır (NFR-09, son 7 yedek saklanır). Dakikada bir çalıştırılır:

```bash
php bin/gorev.php
```

Windows Görev Zamanlayıcı ile dakikada bir çalıştırmak için:

```bash
schtasks /create /sc minute /mo 1 /tn "EvOtel gorev" /tr "php <proje-klasörü>\bin\gorev.php"
```

`<proje-klasörü>` yerine projenin tam yolunu yazın (ör. WAMP'ta `C:\wamp64\www\<klasör-adı>`).

Doğruluk bu göreve bağlı değildir: çakışma kontrolü süresi dolmuş bekletmeleri zaten temizler (lazy expiry). Yönetici panelindeki **Şimdi çalıştır** düğmesi demo içindir. Yedekleri listelemek ve geri yüklemek: `php bin/yedek.php --liste`, `php bin/yedek.php --geri-yukle=<dosya> --evet` ([yedekleme.md](docs/yedekleme.md), geri yükleme denemesi kaydı dahil).

### JSON uç noktaları (AJAX ve kısmi yenileme)

- `GET /api/musaitlik?birim=2&giris=2026-11-20&cikis=2026-11-23&kisi=2` → müsaitlik, gecelik fiyat dökümü, indirim, vergi/ek ücret, toplam, iptal koşulu ve doluysa en çok 3 alternatif tarih. İlan sayfasındaki "Müsaitlik ve fiyatı gör" düğmesi bu ucu sayfa yenilenmeden çağırır.
- `GET /api/rezervasyon/{no}/durum` → rezervasyon durumu ve kalan bekletme süresi. Rezervasyon sayfası bu ucu 5 saniyede bir çağırıp yalnızca durum bölümünü günceller (kısmi yenileme); ilan sahibi onaylayınca veya süre dolunca sayfa yenilenmeden değişir.

Hatalar da JSON döner (`{"basarili":false,"hata":"..."}`; 400, 401, 403, 404, 422, 503). Sunucu hata verirse ya da ulaşılamazsa sayfa ilgili bölümün başında anlaşılır bir uyarı gösterir, son geçerli bilgi ekranda kalır. Ayrıntı: [tasarim.md 12.3 ve 12.5](docs/tasarim.md).

## Testler ve kod kalitesi

```bash
composer test
```

| Komut | Ne yapar |
| --- | --- |
| `composer test` | Tüm PHPUnit testleri, JSON deposunda (413 test; 50 paralel süreçli eşzamanlılık testleri dahil; testlerin kendi varsayılanı `EVOTEL_TEST_STORAGE=json`, uygulamanın varsayılanından bağımsızdır) |
| `composer test:mysql` | Aynı testler MySQL'de (`evotel_test` veritabanı; `EVOTEL_TEST_DB_HOST/PORT/USER/PASSWORD`). Testler her seferinde tabloları boşalttığı için adı `_test` ile bitmeyen veritabanında çalışmaz. |
| `composer test:mysql:yavas` | Yavaş MySQL testi (`EVOTEL_TEST_SLOW=1`; yaklaşık 4 dk, tam hacim): `ornek-veri.sql` içe aktarımının `migrate:fresh` ile aynı veriyi verdiğini ve her durum/tür değerinin temsil edildiğini sınar (`SampleDataDumpEquivalenceTest`; ödeme durumu `beklemede` bilinçli istisnadır). Normal `composer test` ve `composer test:mysql` bu testi atlar. |
| `composer test:hizli` | Eşzamanlılık testleri hariç |
| `composer kapsam` | Satır kapsamı (Xdebug gerekir; HTML rapor `coverage/`) |
| `composer izlenebilirlik` | Testleri koşar, kapsamı ölçer ve [izlenebilirlik tablosunu](docs/izlenebilirlik.md) (kullanıcı hikâyesi / gereksinim → test) üretir |
| `composer test:mysql:izlenebilirlik` | Testleri MySQL'de koşar ve [MySQL izlenebilirlik tablosunu](docs/izlenebilirlik-mysql.md) üretir: ders veritabanı şartları VT-01…VT-08 (bağlantı, 3NF/ER, SQL dosyası, örnek veri, JOIN, indeks, koşullu UPDATE, transaction + satır kilidi) → test. Tek şart: `EVOTEL_TEST_STORAGE=mysql vendor/bin/phpunit --group VT-07` |
| `php bin/kural-boz.php` | Kural bozma deneyi: önemli kuralları geçici olarak bozar, kırılan testleri [kural-bozma-deneyi.md](docs/kural-bozma-deneyi.md) dosyasına yazar, dosyaları geri yükler. Tek deney: `--deney=hafta-sonu` |
| `composer analiz` | PHPStan statik analiz (seviye 6; `src`, `bin`, `config`, `tests`) |
| `composer stil` / `composer stil:duzelt` | PSR-12 kod stili denetimi / otomatik düzeltme |

Son çalıştırma (15.12.2026; PHP 8.3.28, PHPUnit 11.5.57, MySQL 8.4.7): `composer test` JSON deposunda 413 test / 3030 doğrulama (75 atlandı; MySQL'e özel testler), `composer test:mysql` MySQL'de 390 test / 14.810 doğrulama / 2 atlanan (CSV/çerez/composersiz değişikliği öncesi ölçüm, bu değişiklikten sonra yeniden koşulmadı; biri JSON'a özgü, biri yalnızca `composer test:mysql:yavas` ile koşan tam hacim testi), hepsi geçti. `composer analiz` 309 dosyada hatasız, `composer stil` 309 dosyada 0 hata. (Atlanan MySQL testleri nedeniyle iki kipin test sayısı farklıdır.) 50 paralel istekli T-05 hem JSON'da hem MySQL'de 1 başarı, 49 çakışma verdi. Kural bozma deneyinde (15.12.2026) 7 kuralın 7'sinde ilgili testler kırıldı. Ayrıntı: [Test raporu](docs/test-raporu.md).

İzlenebilirlik tablosu 168 gereksinim koduna (47 FR, 21 NFR, 30 BR, 32 AC, 11 UC, 12 CS, 15 T) karşı 361 test metodunu eşler ([izlenebilirlik.md](docs/izlenebilirlik.md)); 413 sayısı veri setli testlerin her çalıştırmasını ayrı sayar.

Bir gereksinimin testlerini çalıştırmak için: `vendor/bin/phpunit --group FR-18` (her test doğruladığı gereksinim kodunu `#[Group]` olarak taşır).

## Aşama 2 ödevi: istenenler ve karşılandığı yer

| Ödev maddesi | Karşılandığı yer |
| --- | --- |
| PHP 8.2+, Composer PSR-4, namespace, PSR-12, framework yok | `composer.json`, `phpcs.xml` (`composer stil`), `ArchitectureTest::testNoFrameworkIsUsed` |
| Tek giriş noktası; router, controller, service, repository, view ayrımı | `public/index.php` → `Kernel` → `Router` → `src/Controller` → `src/Service` → `src/Repository` → `views/` ([tasarim.md 1](docs/tasarim.md)) |
| Form hatasında anlaşılır mesaj ve girilen geçerli değerlerin korunması | Alan bazlı mesajlar; tek formlu sayfalar 422 ile girilen değerlerle, satır içi formlar PRG bozulmadan (`Controller::backWithInput`) — `WebTest::testFormErrorsKeepTheValuesTheUserTyped`, `testInlineFormErrorRedirectsBackKeepingTheTypedValue`, `testCancelFormKeepsTheReasonOnError` |
| POST-Redirect-GET ve flash mesajlar | Başarılı her POST yönlendirmeyle biter; rezervasyonda ayrıca tek kullanımlık anahtar (FR-35) — [tasarim.md 12.6](docs/tasarim.md) |
| Kayıt, giriş, çıkış; `password_hash`; en az iki rol ve sahiplik kontrolü | 3 rol; her rotada erişim kuralı (`config/routes.php`), sahiplik servislerde; `WebTest::testRolesAreEnforcedOnTheServer` |
| Başlangıç verisi betiği | `bin/seed.php` (`composer seed`): 15 kullanıcı, 8 ilan, 16 birim, 54 rezervasyon, 43 yorum |
| JSON dosyalarında veri; her depo için arayüz; servisler arayüze bağımlı | `storage/data/*.json`; `src/Repository/*Interface.php` ve `src/Repository/Json/`; `ArchitectureTest` |
| Okuma/yazma hatalarının ele alınması; `flock`; geçici dosyaya yazıp güvenli değiştirme | `JsonDatabase` (dışlayıcı kilit, geçici dosya + yeniden adlandırma, bozuk dosyada anlaşılır hata ve günlük kaydı) |
| Dosya yüklemede tür ve boyut kontrolü, rastgele dosya adı | `PhotoService` (gerçek MIME, en çok 2 MB, rastgele ad, web kökü dışında saklama) |
| Çekirdek problem testleri; hikâye/gereksinim eşlemesi; geçersiz girdi ve sınır durumları | [docs/izlenebilirlik.md](docs/izlenebilirlik.md) (US-01…US-04 ve her FR/NFR/BR/AC kodu → test) |
| Tekrarlanabilir testler (saat ve rastgelelik denetlenebilir) | `FrozenClock` (sabit saat); rastgele değerler testlerde sonuca etki etmez |
| Mümkün olduğunda bellekte çalışan sahte depo | `tests/Support/InMemory/` (çakışma ve fiyat birim testleri); `ReservationRepositoryContractTest` sahte deponun gerçeğiyle aynı davrandığını gösterir |
| Kural bozulunca ilgili testin kırıldığının gösterilmesi | `php bin/kural-boz.php` → [docs/kural-bozma-deneyi.md](docs/kural-bozma-deneyi.md) |
| En az 10 test; `vendor/bin/phpunit` ile çalışır | Bu belgede "Testler ve kod kalitesi" bölümü |
| Sunucu tarafı doğrulama, URL'deki kimlikle başkasının verisine erişememe, iç ayrıntı göstermeme, `htmlspecialchars` | Servislerde doğrulama ve sahiplik; hata ayrıntısı yalnızca `storage/logs/app.log`; `e()` |
| AJAX'ta beklenmeyen HTTP yanıtında uygun mesaj | `views/layout.php` (`bolumIstegi`, `jsonIstegi`), fiyat önizleme, favori düğmesi — [tasarim.md 12.3](docs/tasarim.md) |
| Kısmi yenileme: JSON yanıtla ekran parçasını güncelleme, hata mesajı | Rezervasyon durumu: `GET /api/rezervasyon/{no}/durum`, 5 saniyede bir; süre kararı sunucuda |
| `docs/ai-gunlugu.md` (yapay zekânın yanıldığı örnek dahil) | [docs/ai-gunlugu.md](docs/ai-gunlugu.md), "Yapay zekânın yanıldığı… durumlar" bölümü |
| `docs/surec-raporu.md` | [docs/surec-raporu.md](docs/surec-raporu.md) |
| İnceleme ve denemelerde bulunan sorunların somut yazılması, düzeltmelerin raporlanması | [docs/hata-kayitlari.md](docs/hata-kayitlari.md) (belirti, yeniden üretme, kök neden, düzeltme, doğrulayan test) |
| Ayrı dallar, PR ile birleştirme, en az bir arkadaştan inceleme, herkesin kendi hesabıyla katkısı | Her iş ayrı dalda ve PR ile birleştirildi; ekip deposuna yükleme her üyenin kendi hesabıyla ve incelemeli PR ile yapılır |

## Ders şartları ve standart tablosu

| Standart | Karşılandığı yer |
| --- | --- |
| **Dil ve yapı:** PHP 8.2+, Composer PSR-4, namespace, PSR-12 | `composer.json` (`App\` → `src/`, `Tests\` → `tests/`), `phpcs.xml`, `.gitattributes` (LF satır sonu) |
| **Mimari:** router, controller, servis, repository, görünüm | `config/routes.php` + `src/Router.php`, `src/Controller`, `src/Service`, `src/Repository`, `views/`; katman kuralları `tests/Unit/ArchitectureTest.php` ile denetlenir |
| **Framework yok** | Çalışma zamanı bağımlılığı yalnızca PHP ve eklentileri (`ArchitectureTest::testNoFrameworkIsUsed`) |
| **Tasarım:** en az 2 desen + gerekçe | Repository, Strategy (fiyat ve iade), State (rezervasyon durumu) — [tasarim.md 5](docs/tasarim.md) |
| **Veri erişimi:** Repository arayüzü; varsayılan PDO + MySQL, alternatif JSON (`EVOTEL_STORAGE=json`) | `src/Repository/*Interface.php`, `src/Repository/Json/`, `src/Repository/MySql/`; seçim tek yerde `Container::repository()` |
| **Veritabanı:** 3NF, SQL migration, seed, JOIN'li rapor | `database/migrations/001–006.sql`, `bin/migrate.php --seed`, `MySqlReservationRepository::reportRows()` ve `database/sorgular/doluluk-gelir-raporu.sql`; 3 görünüm (`v_rezervasyon_detay`, `v_ilan_ozet`, `v_odeme_ozet`), saklı yordam `sp_doluluk_gelir_raporu`, 3 tetikleyici, `ev_temizlik` olayı (`005_gelismis.sql`); analiz sorguları `database/sorgular/analiz-*.sql` (`RANK`, `LAG`, `NTILE`), `ix_reservations_checkin` (`006_analiz_indeksleri.sql`); ayrıntı [veritabani.md](docs/veritabani.md) bölüm 8 |
| **Eşzamanlılık:** transaction ve satır kilidi | MySQL: `BEGIN … SELECT … FOR UPDATE … COMMIT`, kilit bekleme 5 sn, 2 yeniden deneme; JSON: dosya kilidi; koşullu güncelleme + `UNIQUE(birim, gece)`; 50 süreçli testler |
| **Güvenlik:** hazırlıklı ifadeler, `password_hash`, XSS kaçışı, CSRF, `session_regenerate_id`, her işlemde yetki (kontrol listesi, canlı deneme ve bilinen sınırlamalar: [Güvenlik kontrol listesi](docs/guvenlik.md)) | `MySqlDatabase` (`ATTR_EMULATE_PREPARES=false`), `AuthService`, `e()`, `Kernel` (CSRF), `Auth::login` ve parola değişiminde oturum kimliği yenileme, rota yetkisi + servislerde sahiplik denetimi |
| **Etkileşim:** JSON döndüren AJAX ucu | `GET /api/musaitlik` (`ApiController`), `GET /api/rezervasyon/{no}/durum` (JSON ile kısmi yenileme) + 3 kendiliğinden yenilenen HTML bölümü (`/parca/...`); beklenmeyen yanıtta kullanıcıya uyarı |
| **Test:** çekirdek için PHPUnit, izlenebilirlik tablosu | `tests/` (413 test), [Test raporu](docs/test-raporu.md), [docs/izlenebilirlik.md](docs/izlenebilirlik.md) (gerekçeler `tests/izlenebilirlik/` altında), [MySQL izlenebilirliği](docs/izlenebilirlik-mysql.md), [kural bozma deneyi](docs/kural-bozma-deneyi.md) |
| **Kod kalitesi:** PHPStan, hatasız çalışma, anlaşılır hata mesajları | `composer analiz` (seviye 6, testler dahil), alan bazlı doğrulama mesajları, JSON uçta JSON hata, depo erişilemezse 503 ve açıklama |
| **Süreç:** GitHub deposu, anlamlı commit geçmişi, Projects backlog, README | Bu depo; her SRS gereksinimi bir issue, 3 aşama milestone'u, [GitHub Projects panosu](https://github.com/users/Kayazilim/projects/1) (Yapılacak / Yapılıyor / Bitti, SRS önceliği, aşama görünümleri; issue kapanınca veya PR birleşince kart kendiliğinden Bitti'ye geçer), PR ile birleştirme |

Proje kartı ve ortak şartlar:

| Şart | Karşılandığı yer |
| --- | --- |
| Kayıt, giriş, çıkış, en az 2 rol, her sayfada yetki | 3 rol; erişim kuralı her rotada (`config/routes.php`), sahiplik serviste |
| Kritik işlemler POST + CSRF, dosya yükleme kontrolü | `Kernel` (CSRF), `PhotoService` (gerçek MIME, 2 MB, sahte uzantı, sahiplik; oda bazında fotoğraf) |
| Arama/filtre ve rapor ekranı | `/ara` (konum, tarih, kişi, tür, fiyat, puan, oda tipi, olanak, sıralama), `/panel/rapor`, `/yonetim/rapor` |
| HTML, CSS, Bootstrap, resim/ikon dosyası yok, telefonda kullanılabilir | Bootstrap 5 ve modern konaklama teması (`public/assets/app.css`). Beyaz zemin, mercan vurgu, yuvarlak kartlar, hap biçimli arama çubuğu, panelde yan menü. Tasarım belirteçleri Lovable'da hazırlanan prototipten alındı; prototip kodu kullanılmadı. Resim, ikon veya çizim dosyası hazırlanmaz: simgeler Unicode ve emoji, takvim CSS grid; ilan fotoğrafları yalnızca ilan sahibinin yüklediği fotoğraflardır. 375 px genişlikte yatay taşma yok. |
| Sayfanın bir bölümünü kendiliğinden yenileme | Rezervasyon durumu (JSON), müsaitlik takvimi, gelen rezervasyonlar, bildirim sayısı (HTML parça) ([tasarim.md 12.3](docs/tasarim.md)) |
| Koşullu güncelleme ve etkilenen satır kontrolü | `updateStatusIf` (`UPDATE … WHERE id = ? AND status = ?`, `rowCount() === 1`) |
| Örnek veri (en az 10 oda/ev, 3 oda tipi) | 16 birim, 6 oda tipi |
| Kart: tarih bazlı arama, aylık takvim, gecelik döküm, yaşam döngüsü, doluluk ve gelir raporu, resim yükleme | Hepsi uygulandı |
| Yapay zekâ kullanım günlüğü | [docs/ai-gunlugu.md](docs/ai-gunlugu.md) |

**Bonuslar:** PSR-12 ve PHPStan, ek tasarım desenleri (Strategy ×2, State), şifre değiştirme, oturum zaman aşımı (60 dk; sayfanın altındaki sayaç kalan süreyi gösterir, sayfada tıklama ya da yenileme süreyi yeniden başlatır; kendiliğinden yenilenen bölümler etkinlik sayılmaz), sayfalama, CSV dışa aktarma, yazarken sonuç veren canlı arama, sayfa yenilenmeden gönderilen formlar (favori, fiyat önizleme), transaction + satır kilidi, günlük yedek ve geri yükleme.

## Klasör yapısı

### Paket düzeni (ders şablonu → bu depodaki yol)

| Ders şablonu | Bu depodaki yol |
| --- | --- |
| Kök | `README.md`, `composer.json`, `composer.lock` |
| Kod | `public/` (ön denetleyici, `public/assets/` yerel Bootstrap ve tema), `src/`, `views/`, ayrıca `config/` ve `storage/` |
| Veritabanı | `database/schema.sql` (birleşik şema), `database/migrations/001–006` (001–004 tablolar, 005 görünüm/yordam/tetikleyici/olay, 006 analiz indeksi), örnek veri `database/ornek-veri.sql`. **Seed betikleri PHP'dir:** `src/Seed/DemoSeeder.php` (el yapımı demo veri) ve `src/Seed/SyntheticDataSeeder.php` (sabit tohumlu büyük hacim); çalıştırma `bin/seed.php`, `php bin/migrate.php --fresh --seed`, `composer seed` / `composer migrate:fresh`. Kurulum betikleri `bin/` içindedir. |
| Belgeler | `docs/srs.md`, `docs/tasarim.md`, `docs/izlenebilirlik.md`, `docs/test-raporu.md`, `docs/guvenlik.md`, `docs/ai-gunlugu.md`, `docs/surec-raporu.md` ve ekler (`veritabani.md`, `hata-kayitlari.md`, `yedekleme.md`, `izlenebilirlik-mysql.md`, `kural-bozma-deneyi.md`, `tarayici-test-raporu.md`, [asama2-teslim-dokumani.md](docs/asama2-teslim-dokumani.md)) |
| Testler | `tests/` (Unit, Integration, Integration/MySql, Concurrency, Support/InMemory, `izlenebilirlik/`) ve kökteki `phpunit.xml`, `phpstan.neon`, `phpcs.xml` |

### Dizin listesi

```
public/      ön denetleyici (index.php) ve CSS
config/      app.php (süre, limit, oran, depo ve e-posta ayarları), routes.php (adres → controller + yetki),
             yerel.ornek.php (yerel.php örneği: SMTP gibi git'e girmeyen ayarlar)
src/         Core, Controller, Service, Repository (Json, MySql), Model, Support, Exception, Seed
views/       Bootstrap görünümleri (her çıktı e() ile kaçışlanır)
database/    schema.sql (birleşik şema), ornek-veri.sql (örnek veri), migrations/ (001–004 tablolar, 3NF; 005 görünüm, yordam, tetikleyici, olay; 006 analiz indeksi), sorgular/ (JOIN'li rapor sorgusu ve 4 analiz sorgusu `analiz-*.sql`)
bin/         seed.php, gorev.php, migrate.php, yedek.php, izlenebilirlik.php, izlenebilirlik-mysql.php, kural-boz.php, eposta-dene.php
storage/     data (JSON tablolar), uploads, logs, mail (simüle e-posta), backups, ratelimit (hız sınırı sayaçları) – web'den erişilemez
tests/       Unit, Integration, Concurrency, Support/InMemory (bellekteki sahte depolar) (+ bin/rezervasyon-isci.php paralel süreç, bin/sahte-smtp.php)
docs/        srs.md, tasarim.md, veritabani.md, izlenebilirlik.md, izlenebilirlik-mysql.md, test-raporu.md, guvenlik.md, kural-bozma-deneyi.md, surec-raporu.md, hata-kayitlari.md, yedekleme.md, tarayici-test-raporu.md, asama2-teslim-dokumani.md, ai-gunlugu.md, arayüz tasarımları
```

## Belgeler

- [Gereksinimler (SRS v2.4)](docs/srs.md) · [v2.3 kaynak .docx](docs/OTEL_KIRALIK_EV_REZERVASYON_SISTEMI_SRS_v2_3.docx) (v2.4 değişiklikleri yalnızca Markdown'dadır)
- [Tasarım belgesi](docs/tasarim.md) (bölüm 13: Aşama 3 MySQL katmanı; bölüm 14: analizler ve veritabanı nesneleri)
- [İzlenebilirlik: kullanıcı hikâyesi ve gereksinim → test](docs/izlenebilirlik.md)
- [Test raporu](docs/test-raporu.md)
- [Güvenlik kontrol listesi](docs/guvenlik.md)
- [İzlenebilirlik: MySQL veritabanı şartları (VT-01…VT-08) → test](docs/izlenebilirlik-mysql.md)
- [Kural bozma deneyi](docs/kural-bozma-deneyi.md)
- [Süreç raporu](docs/surec-raporu.md)
- [Aşama 2 teslim dokümanı](docs/asama2-teslim-dokumani.md)
- [Hata kayıtları: bulunan hatalar ve düzeltmeleri](docs/hata-kayitlari.md)
- [Veritabanı: indeks gerekçesi, EXPLAIN, eşzamanlılık](docs/veritabani.md)
- [Yedekleme ve geri yükleme](docs/yedekleme.md)
- [Yapay zekâ kullanım günlüğü](docs/ai-gunlugu.md)
