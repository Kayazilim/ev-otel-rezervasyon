# CLAUDE.md — EvOtel (Otel / Kiralık Ev Rezervasyon Sistemi · PHP dersi proje 12)

Bu dosya Claude Code'un (ana oturum ve tüm alt ajanlar) bu depoda uyacağı **bağlayıcı** kuralları toplar.
Kaynaklar: `docs/srs.md` (SRS v2.4), `docs/tasarim.md`, `docs/test-raporu.md`, `docs/guvenlik.md`, `docs/asama2-teslim-dokumani.md`, `docs/surec-raporu.md`,
`docs/izlenebilirlik.md`, `docs/kural-bozma-deneyi.md`, `docs/hata-kayitlari.md`, `docs/tarayici-test-raporu.md`,
`docs/yedekleme.md`, `docs/ai-gunlugu.md`, `README.md`. Bu dosya ile belge çelişirse önce SRS, sonra tasarim.md geçerlidir;
çelişkiyi kullanıcıya bildir. Dil: Türkçe (kod yorumları ve belgeler), satır sonu LF.

---

## 1. Veritabanı (ZORUNLU — ders şartı)

- **MySQL** kullanılır. Bağlantı (ders yürütücüsünün verdiği): kullanıcı **`root`**, şifre **boş** (hiçbir şey yazılmaz).
  Varsayılanlar `config/app.php`: `EVOTEL_DB_HOST=127.0.0.1`, `EVOTEL_DB_PORT=3306`, `EVOTEL_DB_NAME=evotel`,
  `EVOTEL_DB_USER=root`, `EVOTEL_DB_PASSWORD=''`. Şifre hiçbir dosyaya yazılmaz; belgelerde "boş" diye geçer.
- **Varsayılan veri deposu MySQL'dir** (15.12.2026, final aşaması, GitHub #77; `config/app.php` → `'storage' => 'mysql'`).
  Kurulum: WAMP MySQL'i başlat → `composer migrate:fresh` (veya phpMyAdmin'de `database/schema.sql` + `database/ornek-veri.sql`).
  Örnek veri MySQL'de el yapımı demo + `SyntheticDataSeeder` (sabit tohum, `config/app.php` `demo_ek_*`, `demo_gecmis_gun`/`demo_gelecek_gun`; ~27,7 bin rezervasyon, 3 yıllık geçmiş; `migrate:fresh` ~3,5 dk, bellek `seed_memory_limit`);
  **JSON deposuna sentetik veri eklenmez** (kullanıcı kararı, 15.12.2026). JSON deposu `EVOTEL_STORAGE=json` ile hâlâ seçilebilir; testlerin kendi varsayılanı JSON'dur (`EVOTEL_TEST_STORAGE`).
  MySQL testleri: `EVOTEL_TEST_STORAGE=mysql EVOTEL_TEST_DB_PORT=<port> vendor/bin/phpunit` (veritabanı `evotel_test`).
- Tablolar **3NF**'dir ve **Bölüm 3'teki ER diyagramına birebir uyar** (20 tablo). Bilinçli istisnalar yalnızca ER altında yazan
  ikisidir; yeni bir istisna gerekiyorsa önce sor, sonra tasarim.md'ye gerekçesiyle ekle.
- **Tabloları oluşturan SQL**: `database/migrations/001_kullanicilar.sql`, `002_ilanlar.sql`, `003_rezervasyonlar.sql`,
  `004_etkilesim.sql`, `005_gelismis.sql` (görünüm, yordam, tetikleyici, olay; `DELIMITER` içerir, `Migrator` böler),
  `006_analiz_indeksleri.sql` (sırayla bir kez uygulanır, `schema_migrations` tablosu izler). Şema değişikliği **yalnızca yeni numaralı
  migration** ile yapılır; eski migration düzenlenmez.
- **SQL nesneleri** (ER'nin parçası değildir, **ER tabloları değişmez**; nesneler yalnızca yeni numaralı migration ile eklenir/değişir):
  görünümler `v_rezervasyon_detay`, `v_ilan_ozet`, `v_odeme_ozet`; yordam `sp_doluluk_gelir_raporu`; tetikleyiciler
  `trg_reservations_bu_durum` (durum geçişi), `trg_reservations_bu_fiyat` (`total_price` değişmez, BR-16),
  `trg_properties_bd_silme` (kazara ilan silme koruması; `foreign_key_checks = 0` iken atlanır); olay `ev_temizlik`
  (süresi geçmiş jeton ve eski kilitleri siler; rezervasyon durumlarına dokunmaz; test veritabanında kapalıdır).
  Uygulama kodu bunları kullanmaz; ayrıntı `docs/veritabani.md` bölüm 8. Yönetici analizleri `database/sorgular/analiz-*.sql`
  (`RANK`, `LAG`, `NTILE`) ve `MySqlAnalyticsRepository`; eşikleri `config/app.php` `analiz_*`. Ders için tek parça `database/schema.sql` ve **örnek veri SQL dosyası**
  `database/ornek-veri.sql` (phpMyAdmin / `mysql -u root` ile içe aktarılabilir) bulunmalıdır; yoksa veritabani-uzmani ajanı üretir.
- Şema biçimi: InnoDB, `utf8mb4`, para `DECIMAL(10,2)` (TRY), tarih `DATE`/`DATETIME`, sabit seçenekler `ENUM`;
  `reservation_no`, `idempotency_key`, `token_hash`, `file_name` `ascii_bin`. Sütun boyutları servis doğrulamalarıyla eşit.
  Kart numarası gibi hassas ödeme verisi için sütun **yoktur**.
- **En az bir JOIN'li sorgu**: `database/sorgular/doluluk-gelir-raporu.sql` ve `ReservationRepositoryInterface::reportRows()`
  (FR-30, BR-30). JSON deposu aynı birleştirmeyi bellekte yapar; ikisi `ReportServiceTest` ile doğrulanır. Silinmez.
- **İndeks kullanımı ve gerekçesi**: arama ve çakışma sorguları (birim, tarih) indeks kullanır, `EXPLAIN` tam tablo taraması
  göstermez (SRS NFR). Her `KEY`/`UNIQUE KEY`'in hangi sorguyu hızlandırdığı veya hangi kuralı koruduğu `docs/veritabani.md`
  içinde EXPLAIN çıktısıyla yazılır. Mevcut önemli indeksler:
  `ix_reservations_overlap (unit_id, status, check_in, check_out)` → çakışma sorgusu ·
  `ix_reservations_hold (status, expires_at)` → süresi dolan bekletmeler ·
  `uq_nights_unit_night (unit_id, night_date)` → çift rezervasyona son savunma ·
  `ix_properties_status_city (status, city)` → arama · `uq_reservations_idempotency` → çift gönderim (FR-35) ·
  `uq_reviews_reservation` → rezervasyon başına tek yorum ·
  `ix_reservations_checkin (check_in, status, unit_id, customer_id)` (006) → `check_in` aralığıyla başlayan analiz sorguları
  (müşteri segmenti, iptal/ret; aylık trend de tek aralık taramasıyla kullanır, bkz. `docs/veritabani.md` 8.6). Yeni sorgu eklenince gerekçe de güncellenir.
- SQL **yalnızca PDO hazırlanmış ifadeleri** (`?`) ile ve **yalnızca `src/Repository/MySql/`** içinde; `ATTR_EMULATE_PREPARES=false`.
  Ekle-veya-güncelle: `INSERT … ON DUPLICATE KEY UPDATE col = ?` (`VALUES()` ve satır takma adı yok — MySQL 8/MariaDB uyumu).
  MySQL 1062 → `UniqueConstraintException`; 1205/1213 → en çok 2 yeniden deneme → `BusyException`.
- Test veritabanı ayrıdır: `evotel_test`. Adı `_test` ile bitmeyen veritabanında testler çalışmaz (tabloları boşaltırlar;
  boşaltma `DELETE` + `AUTO_INCREMENT = 1`, `TRUNCATE` değil).

## 2. Eşzamanlılık (ZORUNLU — kartta "aynı anda iki kullanıcı" riski)

- **Koşullu UPDATE + etkilenen satır sayısı**: durum değişikliği yalnızca
  `UPDATE reservations SET … WHERE id = ? AND status = ?` ile yapılır ve `rowCount() === 1` kontrol edilir; 0 ise kayıt
  başkasınca değiştirilmiştir → işlem reddedilir (çakışma) (`ReservationRepositoryInterface::updateStatusIf`).
  Yalnızca `id`'ye göre güncelleme yazılmaz; JSON'da da `$r['id'] === $id && $r['status'] === $expected->value` korunur.
- **Transaction ve satır kilidi**: rezervasyon oluşturma tek atomik işlemdir. MySQL'de `BEGIN` → işlemin **ilk adımında**
  `SELECT id FROM bookable_units WHERE id = ? FOR UPDATE` (`lockUnit`, idempotency kontrolünden önce) → süresi dolmuş
  bekletmeleri temizle (lazy expiry) → müsaitliği ve fiyatı yeniden doğrula → `createWithNights` (rezervasyon + geceler +
  fiyat kalemleri) → `COMMIT`; herhangi bir hatada `ROLLBACK`, yarım kayıt kalmaz. `lockUnit` işlem dışında çağrılırsa programlama hatasıdır.
- Kilit bekleme `innodb_lock_wait_timeout = 5` sn, en çok **2 yeniden deneme**, sonra `BusyException` → 503
  "Yoğunluk var, lütfen tekrar deneyin". Yalıtım düzeyi **READ COMMITTED** (REPEATABLE READ'e geçilmez).
- **Üç katmanlı koruma** korunur: (1) `BookingConflictService` uygulama kuralı, (2) transaction + birim satır kilidi,
  (3) `reservation_nights` üzerinde `UNIQUE(unit_id, night_date)` — kaldırılmaz (JSON'da `JsonSchema` aynı kısıtı uygular).
  Durum tetikleyicisi `trg_reservations_bu_durum` bunlara **dördüncü savunma katmanı** olarak eklenir (uygulamayı atlayan
  doğrudan SQL'de geçersiz durum geçişini reddeder); uygulama kontrolünün (`ReservationStateMachine`, koşullu UPDATE) yerine geçmez, onlar kaldırılmaz.
- Aşama 2 JSON deposu: tüm yazma `JsonDatabase::transaction()` içinde tek `flock(LOCK_EX)` altında, `.tmp` + `.journal.json`
  + atomik `rename()`. `file_put_contents` ile doğrudan yazma yok.
- Doğrulama: `tests/Concurrency/ParallelReservationTest.php` — 50 paralel istekte **tam 1 başarı, 49 çakışma** (T-05); uygulama
  kontrolleri kapalıyken de yalnızca UNIQUE ile 1 başarı (`testT05b…`). Eşzamanlılıkla ilgili değişiklikten sonra hem
  `composer test` hem `composer test:mysql` çalıştırılır.

---

## 3. ER Diyagramı (BAĞLAYICI — kesinlikle bu diyagrama bağlı kalınır)

Kaynak: `docs/tasarim.md` Bölüm 3. Tablo, sütun, PK/FK/UK ve ENUM değerleri **bu diyagramdan sapamaz**: tablo/sütun eklemek,
silmek, yeniden adlandırmak, tip veya ENUM değiştirmek önce kullanıcıya sorulur; onaylanırsa diyagram (tasarim.md + bu dosya),
migration, `JsonSchema.php`, model ve her iki depo birlikte güncellenir. Sınıf ve tablo adları SRS 4.7 ile birebir aynı kalır.
Fiziksel tipler (ör. `int` → `INT UNSIGNED`, `string` → `VARCHAR/TEXT`), ek indeksler ve CHECK kısıtları diyagramla çelişmediği sürece serbesttir.
`||--|{` (en az bir birim / en az bir fiyat kalemi) kuralları uygulama katmanında sağlanır.

ER diyagramı SRS Bölüm 7 ile hizalanmıştır. Aşama 2'de her tablo `storage/data/<tablo>.json` dosyasıdır ve aynı anahtar/benzersizlik kısıtları `src/Repository/Json/JsonSchema.php` içinde uygulanır.

```mermaid
erDiagram
    USERS ||--o{ PROPERTIES : "sahip olur"
    USERS ||--o{ RESERVATIONS : "yapar"
    USERS ||--o{ REVIEWS : "yazar"
    USERS ||--o{ FAVORITES : "ekler"
    USERS ||--o{ NOTIFICATIONS : "alır"
    USERS ||--o{ COMPLAINTS : "gönderir"
    USERS ||--o{ PASSWORD_RESET_TOKENS : "talep eder"
    USERS |o--o{ AUDIT_LOGS : "işlem yapar"

    PROPERTIES ||--|{ BOOKABLE_UNITS : "içerir"
    PROPERTIES ||--o{ PHOTOS : "sahiptir"
    PROPERTIES ||--o{ PROPERTY_AMENITIES : "sunar"
    AMENITIES ||--o{ PROPERTY_AMENITIES : "ilan listesinde yer alır"
    PROPERTIES ||--o{ PRICE_RULES : "sezon, hafta sonu, uzun konaklama"
    PROPERTIES ||--o{ PRICING_RULES : "vergi ve ek ücret"
    PROPERTIES ||--o{ FAVORITES : "favorilenir"
    PROPERTIES |o--o{ COMPLAINTS : "hakkında"

    BOOKABLE_UNITS |o--o{ PRICE_RULES : "birime özel kural"
    BOOKABLE_UNITS |o--o{ PHOTOS : "birime ait"
    BOOKABLE_UNITS ||--o{ CALENDAR_ENTRIES : "istisna tanımlanır"
    BOOKABLE_UNITS ||--o{ RESERVATIONS : "ayrılır"
    BOOKABLE_UNITS ||--o{ RESERVATION_NIGHTS : "geceleri tutulur"

    RESERVATIONS ||--o{ RESERVATION_NIGHTS : "engelleyen geceler"
    RESERVATIONS ||--|{ RESERVATION_CHARGES : "kalemlere ayrılır"
    RESERVATIONS ||--o{ PAYMENTS : "ödenir"
    RESERVATIONS ||--o| REVIEWS : "yorumlanır"
    RESERVATIONS |o--o{ COMPLAINTS : "hakkında"

    USERS {
        int id PK
        string first_name
        string last_name
        string email UK
        string password_hash
        enum role "musteri, ilan_sahibi, yonetici"
        enum status "aktif, kisitli"
        datetime created_at
    }
    LOGIN_ATTEMPTS {
        string email PK
        int failed_count
        datetime last_failed_at
        datetime locked_until "NULL olabilir"
    }
    PROPERTIES {
        int id PK
        int owner_id FK
        string name
        enum type "otel, kiralik_ev"
        text description
        string address
        string city
        enum booking_mode "aninda, onayli"
        enum cancellation_policy "esnek, orta, kati"
        enum status "taslak, aktif, pasif, kaldirildi"
    }
    BOOKABLE_UNITS {
        int id PK
        int property_id FK
        string name "UK (property_id, name)"
        enum room_type "tek_kisilik, cift_kisilik, aile, suit, mustakil_ev, daire"
        int capacity
        decimal base_price "DECIMAL(10,2)"
        enum status "aktif, pasif"
    }
    PHOTOS {
        int id PK
        int property_id FK
        int unit_id FK "NULL olabilir"
        string file_name UK "rastgele üretilir"
        string mime_type
        int size_bytes
        int sort_order
    }
    AMENITIES {
        int id PK
        string name UK
    }
    PROPERTY_AMENITIES {
        int property_id PK, FK
        int amenity_id PK, FK
    }
    CALENDAR_ENTRIES {
        int id PK
        int unit_id FK "UK (unit_id, date)"
        date date
        enum status "acik, kapali"
        decimal special_price "NULL olabilir"
    }
    PRICE_RULES {
        int id PK
        int property_id FK
        int unit_id FK "NULL: tüm birimler"
        enum type "sezon, hafta_sonu, uzun_konaklama"
        string name
        date start_date "yalnızca sezon"
        date end_date "yalnızca sezon"
        int min_nights "yalnızca uzun konaklama"
        decimal value "DECIMAL(10,2)"
        enum value_type "yuzde, sabit"
        int priority
    }
    PRICING_RULES {
        int id PK
        int property_id FK
        string name
        enum type "vergi, ek_ucret"
        enum calc_method "yuzde, gecelik_sabit, rezervasyon_basina_sabit"
        decimal value "DECIMAL(10,2)"
    }
    RESERVATIONS {
        int id PK "UK (id, unit_id)"
        string reservation_no UK "RZ-YYYYMMDD-XXXXXX"
        int customer_id FK
        int unit_id FK
        date check_in "CHECK check_out > check_in"
        date check_out
        int guest_count
        enum status "beklemede, onaylandi, iptal_edildi, reddedildi, suresi_doldu, tamamlandi"
        datetime expires_at
        decimal total_price "DECIMAL(10,2)"
        enum cancellation_policy "anlık görüntü (BR-29)"
        string idempotency_key UK
        string contact_name
        string contact_phone
        string note "NULL olabilir"
        string cancel_reason
        datetime cancelled_at
        decimal refund_amount "DECIMAL(10,2)"
        datetime created_at
        datetime updated_at
    }
    RESERVATION_NIGHTS {
        int reservation_id PK, FK
        date night_date PK
        int unit_id FK "UK (unit_id, night_date)"
    }
    RESERVATION_CHARGES {
        int id PK
        int reservation_id FK
        enum type "konaklama_gecesi, indirim, vergi, ek_ucret"
        date night_date "yalnızca konaklama gecesi"
        string description
        decimal amount "DECIMAL(10,2); indirim eksi"
    }
    PAYMENTS {
        int id PK
        int reservation_id FK
        string provider_ref UK
        decimal amount "DECIMAL(10,2)"
        decimal refund_amount "DECIMAL(10,2)"
        string currency
        enum status "beklemede, basarili, basarisiz, kismen_iade, iade_edildi"
        datetime created_at
    }
    REVIEWS {
        int id PK
        int reservation_id FK, UK
        int customer_id FK
        tinyint rating "1-5"
        text comment
        enum moderation_status "yayinda, incelemede, gizlendi"
        datetime created_at
    }
    FAVORITES {
        int user_id PK, FK
        int property_id PK, FK
        datetime added_at
    }
    NOTIFICATIONS {
        int id PK
        int user_id FK
        string type
        string message
        boolean is_read
        datetime created_at
    }
    COMPLAINTS {
        int id PK
        int sender_id FK
        int property_id FK "NULL olabilir"
        int reservation_id FK "NULL olabilir"
        text description
        enum status "yeni, inceleniyor, cozuldu, reddedildi"
        text admin_note
        datetime created_at
    }
    AUDIT_LOGS {
        int id PK
        int actor_id FK "sistem islemlerinde NULL"
        string entity_type
        int entity_id
        string action
        string old_value
        string new_value
        string reason
        datetime created_at
    }
    PASSWORD_RESET_TOKENS {
        int id PK
        int user_id FK
        string token_hash UK
        datetime expires_at
        datetime used_at "NULL olabilir"
    }
```

### Normalizasyon Gerekçesi

Her varlık kendi tablosunda tutulmuş, tekrarlayan veriler (fotoğraf, olanak, gece, fiyat kalemi, favori) ara veya alt tablolara ayrılarak **1NF** sağlanmıştır. Bileşik anahtarlı tablolarda (`PROPERTY_AMENITIES`, `FAVORITES`, `RESERVATION_NIGHTS`) yalnızca anahtarın tamamına bağlı sütunlar bırakıldığı için **2NF** sağlanır. Müşteri, ilan veya şehir gibi bilgiler yalnızca bir tabloda tutulur ve diğer tablolar bunlara FK ile bağlanır; böylece anahtar olmayan sütunlar arasında geçişli bağımlılık kalmaz ve **3NF** sağlanır. Yorumun ait olduğu ilan da ayrı bir sütunda tutulmaz; `REVIEWS ⋈ RESERVATIONS ⋈ BOOKABLE_UNITS` birleştirmesiyle bulunur.

**Bilinçli iki istisna:**

1. `RESERVATION_NIGHTS.unit_id`: Kesin 3NF'ye göre fazlalıktır; ancak veritabanının `UNIQUE (unit_id, night_date)` kısıtını uygulayabilmesi için gereklidir. Bu kısıt çift rezervasyona karşı son savunmadır. Tutarsızlığı `(reservation_id, unit_id)` bileşik FK'si önler.
2. `RESERVATIONS.total_price`: `RESERVATION_CHARGES` toplamından türetilebilir; ancak fiyat anlık görüntüsü olarak bilinçli saklanır (BR-16) ve testle kalemlerin toplamına eşitliği doğrulanır.

---

## 4. Mimari ve katman kuralları

- İstek yolu: `public/index.php → Kernel → Router → Controller → Service → *RepositoryInterface → Json*/MySql*Repository`, çıktı `views/`.
  Her katman yalnızca hemen altındakini çağırır; `tests/Unit/ArchitectureTest.php` denetler (ihlal testi kırar).
- **Controller**: yalnızca istek verisini alır, ilgili Service'i çağırır, görünüm seçer. SQL, hesap, doğrudan Repository yok.
  **Service**: iş kuralları; `$_POST` okumaz, HTML üretmez, PDO/`file_get_contents` çağırmaz, yalnızca `…RepositoryInterface` bilir.
  **Repository**: yalnızca okur/yazar, iş kuralı yok. **Model**: sade veri. **View**: yalnızca HTML, her çıktı `e()` ile kaçışlanır.
- Depo seçimi tek yerde: `src/Core/Container.php` → `repository(Arayüz, JsonX, MySqlX)`. Veritabanı değişince yalnızca
  `src/Repository/` ve Container fabrikaları değişir. Yeni depo hem `Json*Repository` hem `MySql*Repository` olarak yazılır ve
  `ReservationRepositoryContractTest` sözleşmesine uyar.
- **Framework yasak** (Laravel, Symfony, React, Tailwind vb.). PHP ≥ 8.2, `declare(strict_types=1)`, PSR-4 (`App\` → `src/`,
  `Tests\` → `tests/`), PSR-12. Composer bağımlılıkları yalnızca PHPUnit/PHPStan/PHPCS.
- Tasarım desenleri korunur: Repository; Strategy (fiyat `src/Service/Pricing/`, iade `src/Service/Refund/` + `CancellationPolicyFactory`);
  State (`src/Service/State/`, `ReservationStateMachine::transition()`). Yeni fiyat kuralı/politika = yeni sınıf; if/switch zinciri eklenmez.
- Tüm sayısal ayarlar (süre, limit, oran) yalnızca `config/app.php`'de; koda gömülmez (`SettingsTest` SRS ile eşleşmesini denetler).
  Gizli/yerel değerler `config/yerel.php`'de (git'e girmez).
- Saat her yerde `ClockInterface` (sunucuda `SystemClock`, testte `FrozenClock` = 1 Kasım 2026 10:00); görünümlerde
  `date()`/`time()`/`new DateTimeImmutable('today')` yok, `Kernel`'in paylaştığı `$clockNow` kullanılır. Saat dilimi Europe/Istanbul.
- Para kuruş cinsinden `int` (`src/Support/Money.php`), float yok; yuvarlama kuruşa yarıdan yukarı. JSON'da para `"1080.00"` metni.

## 5. Çekirdek iş kuralları (SRS — sayılar birebir)

- **Yarı açık aralık** `[giriş, çıkış)`: çakışma `A.giriş < B.çıkış VE B.giriş < A.çıkış`; tek karşılaştırma `DateRange::overlaps`.
  Çıkış günü başka rezervasyonun giriş günü olabilir (10–12 doluyken 12–14 ve 08–10 serbest; 09–11, 11–13, 10–11 red). `<` asla `<=` yapılmaz.
- Çakışma kuralının **tek kopyası** `BookingConflictService` (assertAvailable, reserveNights, releaseNights, unavailableNights,
  alternatifler); arama, takvim ve rezervasyon aynı kodu kullanır. Çakışma yalnızca aynı birimde aranır.
- Engelleyen durumlar yalnızca **Beklemede (expires_at geçmemiş)** ve **Onaylandı**. Gece kaydı (`reservation_nights`) doluluğun
  tek kaynağıdır; `calendar_entries` yalnızca ilan sahibinin açık/kapalı ve özel fiyat istisnasıdır. Satır sayısı = çıkış − giriş.
- Bekletme: anında modda **10 dk**, onaylı modda **24 saat**; lazy expiry (görev çalışmasa da süresi dolan engellemez; `expires_at`+1 sn geçersiz).
- Tarih: giriş < çıkış, aynı gün yok, giriş bugünden önce olamaz, en çok **30 gece**, en çok **365 gün** ileri; kişi ≤ kapasite;
  ilan sahibi kendi ilanına rezervasyon yapamaz (BR-19). Çakışmada 409, dolu geceler listelenir, en çok **3 alternatif**.
- Durumlar: Beklemede, Onaylandı, İptal Edildi, Reddedildi, Süresi Doldu, Tamamlandı. Beklemede → Onaylandı/Reddedildi/İptal/Süresi Doldu;
  Onaylandı → İptal/Tamamlandı; diğerleri son durum. Tabloda olmayan geçiş reddedilir ve denetim kaydına yazılır.
- İdempotency anahtarı (FR-35): aynı anahtar mevcut rezervasyonu gösterir. Numara `RZ-YYYYMMDD-XXXXXX`.
- Fiyat (BR-23–26): istisna varsa kesin fiyat; yoksa temel × (1+sezon%) × (1+hafta sonu%); hafta sonu **Cuma ve Cumartesi** gecesi
  (`[5, 6]`); çakışan sezonda en yüksek öncelik; uzun konaklamada ulaşılan **en yüksek eşik**, ayrı eksi kalem; vergi indirimli tutar
  üzerinden. Referans: AC-23 = **4.420,00 TL**, AC-24 = **9.523,80 TL**. Döküm toplamı = toplam. Kurallar sonradan değişse de rezervasyon tutarı değişmez.
- İade (BR-17, snapshot BR-29): Esnek ≥1 gün %100; Orta ≥5 gün %100, 1–4 gün %50; Katı ≥14 gün %50, 1–13 gün %0; giriş günü iptal yok.
  Ret, ilan sahibi/yönetici iptali ve süre dolumunda %100 iade; ödemesiz Beklemede iptalinde iade 0.
- Ödeme simüle edilir; kart verisi saklanmaz. İlanlar fiziksel silinmez (`kaldirildi`). Raporlar BR-30 formülüyle.

## 6. Güvenlik ve arayüz

- Tüm POST'larda CSRF (419), `password_hash`/`password_verify`, girişte `session_regenerate_id`, 5 hatalı giriş → 15 dk kilit,
  oturum zaman aşımı 60 dk (`/parca/` ve `GET /api/` istekleri süreyi uzatmaz, oturumsuz → 401). Rol ve **kayıt sahipliği sunucuda**.
- Parola sıfırlama jetonu SHA-256 özetle, 60 dk, tek kullanımlık. Günlüklerde parola, jeton, kişisel veri yok. Kullanıcıya dosya yolu/teknik ayrıntı gösterilmez.
- Fotoğraf: yalnızca JPEG/PNG/WebP, gerçek MIME + uzantı, ≤ 2 MB, 32 hex rastgele ad, `storage/uploads` (web kökü dışı), sahiplik.
- HTTP eşlemesi: Validation 422, Forbidden 403, NotFound 404, Conflict/PriceChanged/InvalidTransition 409, Busy/StorageUnavailable/Mail 503.
- **Resim, ikon veya çizim dosyası hazırlanmaz** (GD dahil); simgeler emoji, takvim CSS grid. Örnek veri fotoğraf üretmez.
- Arayüz PHP görünümleri + **yerel** Bootstrap 5.3.3 (`public/assets/`); CDN/dış font yok. Tema `public/assets/app.css`
  (mercan `#C93650`, ikincil metin `#5f6672`). WCAG 2.1 AA: kontrast ≥ 4,5:1, etiketli alanlar, görünür odak, select'ler
  `onchange` ile gönderilmez (Göster/Uygula), 375 px'te yatay taşma yok.
- Formlar: başarılı POST → PRG + flash; tek formlu hata → 422 + değerler korunur (parola hariç); satır içi formlar
  `Controller::backWithInput` / `Session::flashForm` / `View::old`. `tryFrom(...) ?? varsayılan` kalıbı kullanılmaz.
  `<script>` içine URL `json_encode(..., JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR)` ile verilir, `e()` ile değil.
- Rotalar Türkçe (`/giris`, `/ara`, `/ilan/{id}`, `/panel/…`, `/yonetim/…`, `/parca/…`, `/api/…`), `config/routes.php`'de erişim kuralıyla.

## 7. Test ve kalite kapıları

- Bir iş bitmeden: `composer test` (PHPUnit), `composer analiz` (PHPStan seviye 6), `composer stil` (PHPCS PSR-12) **0 hata**;
  MySQL'e dokunan değişiklikte `composer test:mysql` de. Çekirdek servislerde satır kapsamı ≥ %90.
- MySQL testleri `tests/Integration/MySql/` ve `MySqlStorageTest` içindedir (`#[Group('mysql')]`, JSON kipinde atlanır). Ders veritabanı şartları VT-01 (bağlantı) · VT-02 (3NF/ER) · VT-03 (SQL dosyası) · VT-04 (örnek veri) · VT-05 (JOIN) · VT-06 (indeks) · VT-07 (koşullu UPDATE) · VT-08 (transaction + satır kilidi) kodlarıyla `#[Group('VT-0x')]` olarak bağlanır; `docs/izlenebilirlik-mysql.md` elle düzenlenmez. `MySqlSchemaErTest` ER diyagramını tasarim.md'den okuyup veritabanıyla karşılaştırır: ER değişirse bu test kırılır.
- Testler SRS koduna `#[Group('FR-18')]` veya test adıyla bağlanır; `docs/izlenebilirlik.md` ve `docs/kural-bozma-deneyi.md`
  elle düzenlenmez (`composer izlenebilirlik`, `php bin/kural-boz.php`). Çekirdek kural değişince `php bin/kural-boz.php` 7/7 yakalamalı.
- Çekirdek birim testleri `tests/Support/InMemory/` sahte depolarıyla; entegrasyon testleri `sys_get_temp_dir()` altında geçici depoyla.
- Hata düzeltmede önce hatayı yakalayan test yazılır (düzeltme geri alınınca kırılmalı).

## 8. Belgeler (her değişiklikte güncel)

- **`docs/ai-gunlugu.md` — Yapay zekâ günlüğü**: mevcut dosya korunur, yeni kayıt **"Kayıtlar" bölümünün başına** eklenir
  (`### GG.AA.YYYY · Üye · Araç (model) · Konu` + `Alan | İçerik` tablosu: Amaç, İstem özeti, Çıktı, Doğrulama). Her kayıtta
  yapay zekânın önerileri **Kabul edilen / Değiştirilerek kabul edilen / Reddedilen** başlıklarında, **her biri gerekçesiyle**
  yazılır; kullanılan alt ajanlar ve modelleri belirtilir. Yanılgılar "Yapay zekânın yanıldığı…" tablosuna da satır olarak eklenir.
- `docs/hata-kayitlari.md`: her hata sıradaki `H-NN` (sonraki H-19): belirti, yeniden üretme, kök neden, düzeltme, test, PR.
- `docs/veritabani.md`: şema özeti, 3NF, indeks gerekçeleri (EXPLAIN), eşzamanlılık yöntemi. `docs/yedekleme.md`: geri yükleme denemesi satırları silinmez.
- `README.md` kurulum adımları değişiklikle uyumlu. Belgelerde şifre, e-posta adresi, kişisel bilgi yazılmaz (demo hesaplar `@evotel.test`).

## 9. Güvenli çalışma

- Ekip deposuna (`ekip` uzak deposu, utkucamuzcu07/ev-otel-rezervasyon) **asla push/PR yok**; yalnızca `origin`
  (Kayazilim/ev-otel-rezervasyon). Commit/push yalnızca kullanıcı isteyince. `paylasim/` paketleri korunur.
- Eski klasör `C:\wamp64\www\ev-otel-rezervasyon` ve 3306'daki çalışan evotel veritabanına dokunulmaz. Deneme için geçici MySQL:
  `C:\wamp64\bin\mysql\mysql8.4.7\bin\mysqld --no-defaults --initialize-insecure --datadir=<scratchpad>`, sonra
  `--port=3310 --bind-address=127.0.0.1`; uygulama/testler `EVOTEL_DB_PORT=3310`; iş bitince
  `mysqladmin --protocol=TCP -h 127.0.0.1 -P 3310 -u root shutdown`.
- Ders kuralıyla çelişen istek gelirse önce kuralı alıntıla, uyan seçenek öner, onaydan sonra uygula.

## 10. Komutlar

```
composer install | composer seed | composer serve (http://localhost:8000)
composer migrate | composer migrate:fresh (siler + örnek veri) | php bin/migrate.php --fresh --seed
composer test | composer test:hizli | composer test:mysql | composer kapsam | composer izlenebilirlik
composer test:mysql:izlenebilirlik (MySQL testleri + docs/izlenebilirlik-mysql.md) | EVOTEL_TEST_STORAGE=mysql vendor/bin/phpunit --group VT-07
composer analiz | composer stil | composer stil:duzelt | vendor/bin/phpunit --group FR-18
php bin/gorev.php (dakikada bir: süre dolumu, tamamlama, günlük yedek) | php bin/yedek.php [--liste | --geri-yukle=<dosya> --evet]
php bin/kural-boz.php [--deney=hafta-sonu] | php bin/eposta-dene.php --kontrol
```

---

## 11. Alt ajan (subagent) kullanımı

Ana oturum (Opus) planlar, işi böler, **kod incelemesini (code review) kendisi yapar** ve son kararı verir.
Tanımlar `.claude/agents/` klasöründedir:

| Ajan | Model | Ne için |
| --- | --- | --- |
| `gelistirici` | sonnet | Rutin kod işleri: servis/depo/controller/görünüm değişikliği, test yazma |
| `veritabani-uzmani` | sonnet | MySQL şeması (ER'e bağlı), migration, `schema.sql` / `ornek-veri.sql`, JOIN, indeks + EXPLAIN, transaction/kilit |
| `test-dogrulayici` | sonnet | `composer test`, `test:mysql`, `analiz`, `stil` çalıştırıp özetleme, kırılan testin nedenini bulma (kod düzeltmez) |
| `belge-yazici` | sonnet | `docs/*.md`, README, yapay zekâ günlüğü taslakları |
| `basit-isci` | haiku | **Yalnızca en basit işler**: dosya listeleme, grep ile arama/sayma, bir değeri bulup söyleme. Kod yazmaz, karar vermez. |

- Bağımsız işler için **birden fazla alt ajan paralel** çalıştırılır (gerekirse ikiden fazla sonnet). Aynı dosyaya iki ajan
  aynı anda yazmaz; dosya kümeleri ayrılır.
- Haiku'ya düşünme veya kod gerektiren iş verilmez; şüphede sonnet.
- Alt ajan çıktısı rapordur, kanıt değildir: ana oturum diff'i okur, testleri yeniden çalıştırır, sonra kabul eder.
- Her alt ajan kullanımı ve ana oturumun inceleme kararı (kabul / değiştirildi / reddedildi + gerekçe) yapay zekâ günlüğüne yazılır.
