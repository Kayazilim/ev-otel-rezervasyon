# EvOtel Veritabanı Belgesi (MySQL)

Bu belge MySQL şemasını, kurulumu, JOIN'li sorguyu, indeks gerekçelerini, `EXPLAIN` çıktılarını ve eşzamanlılık düzenini anlatır. Şema **bağlayıcı ER diyagramına** uyar: [`CLAUDE.md` Bölüm 3](../CLAUDE.md) ve [`docs/tasarim.md` Bölüm 3](tasarim.md) (aynı diyagram). Şemada ER'den sapma yoktur.

## 1. Bağlantı ve kurulum

### 1.1 Bağlantı ayarları

| Ayar | Ortam değişkeni | Varsayılan |
| --- | --- | --- |
| Sunucu | `EVOTEL_DB_HOST` | `127.0.0.1` |
| Port | `EVOTEL_DB_PORT` | `3306` |
| Veritabanı | `EVOTEL_DB_NAME` | `evotel` |
| Kullanıcı | `EVOTEL_DB_USER` | `root` |
| Parola | `EVOTEL_DB_PASSWORD` | boş |

Ayarlar `config/app.php` içinde okunur (satır 23-27). Parola hiçbir dosyaya yazılmaz; WAMP'ta `root` kullanıcısının parolası boştur. Karakter kümesi `utf8mb4`, motor InnoDB'dir.

### 1.2 Kurulum adımları

Yol A, migration ile (önerilen):

```
composer migrate          # php bin/migrate.php          -> yalnızca bekleyen migration'ları uygular
composer migrate:fresh    # php bin/migrate.php --fresh --seed -> tabloları silip baştan kurar, örnek veriyi yükler
```

Başka bir sunucu/veritabanı için örnek (bu belgedeki EXPLAIN denemeleri böyle kuruldu):

```
EVOTEL_DB_PORT=3310 EVOTEL_DB_NAME=evotel_explain php bin/migrate.php --fresh --seed
```

Yol B, tek dosya ile (phpMyAdmin "İçe aktar" veya komut satırı):

```
mysql -u root < database/schema.sql                                # 1) tablolar ve ilişkiler (evotel veritabanını da oluşturur)
mysql -u root --default-character-set=utf8mb4 < database/ornek-veri.sql   # 2) örnek veri
```

### 1.3 Çalıştırma sırası

| Sıra | Dosya / betik | Ne yapar |
| --- | --- | --- |
| 1 | `database/migrations/001_kullanicilar.sql` | `users`, `login_attempts`, `password_reset_tokens` |
| 2 | `database/migrations/002_ilanlar.sql` | `properties`, `bookable_units`, `photos`, `amenities`, `property_amenities`, `calendar_entries`, `price_rules`, `pricing_rules` |
| 3 | `database/migrations/003_rezervasyonlar.sql` | `reservations`, `reservation_nights`, `reservation_charges`, `payments` |
| 4 | `database/migrations/004_etkilesim.sql` | `reviews`, `favorites`, `notifications`, `complaints`, `audit_logs` |
| 5 | `database/migrations/005_gelismis.sql` | 3 görünüm (`v_rezervasyon_detay`, `v_ilan_ozet`, `v_odeme_ozet`), saklı yordam `sp_doluluk_gelir_raporu`, 3 tetikleyici, olay `ev_temizlik` (bölüm 8); tablo eklemez |
| 6 | `database/migrations/006_analiz_indeksleri.sql` | `reservations` üzerinde `ix_reservations_checkin` (bölüm 8.6); yönetici analiz sorguları için |
| 7 | Örnek veri: `src/Seed/DemoSeeder.php` + `src/Seed/SyntheticDataSeeder.php` (`bin/seed.php`) veya `database/ornek-veri.sql` | El yapımı demo verisi + sabit tohumlu sentetik veri |

Sıra yabancı anahtarlardan gelir: her migration yalnızca önceki dosyalarda oluşturulmuş tablolara bağlanır; 005 görünüm ve tetikleyicileri tablolar var olduktan sonra kurar. `bin/migrate.php` 1–6'yı dosya adı sırasıyla bir kez uygular (`--seed` ile 7'yi de çalıştırır; 005 `DELIMITER` içerdiği için `Migrator` komutları kendisi böler); `database/schema.sql` 1–6'nın aynı sırayla birleştirilmiş kopyasıdır. Şemanın ER diyagramıyla uyumu `tests/Integration/MySql/MySqlSchemaErTest.php` ile her MySQL test koşusunda denetlenir (diyagram `docs/tasarim.md`'den okunur).

Tam hacimli örnek veri büyüktür: `composer migrate:fresh` yaklaşık 3,5 dakika sürer (206 sn ölçüldü). Seeder bellek sınırını `config/app.php` `seed_memory_limit` (1G) ile `bin/migrate.php` ve `bin/seed.php` kendisi yükseltir; varsayılan `memory_limit=128M` ile de kurulum çalışır (tepe 44 MB, 211 sn).

`database/schema.sql`, `database/migrations/001-006` dosyalarının sırayla birleştirilmiş halidir ve `evotel` veritabanını kendisi oluşturur. Migration'lar `schema_migrations` tablosunda izlenir (bu tablo ER'in parçası değil, kurulum aracının defteridir). Şema değişikliği her zaman yeni bir `00N_*.sql` dosyasıyla yapılır; mevcut migration düzenlenmez.

Not: Örnek veri iki yoldan yüklenir: `composer migrate:fresh` (PHP `DemoSeeder`, tarihler bugüne göre) veya `database/ornek-veri.sql` (aynı seeder'ın 15.12.2026 tarihli `mysqldump` çıktısı, yaklaşık 32 MB: el yapımı demo verisi + `SyntheticDataSeeder`'ın sabit tohumlu sentetik verisi; 655 kullanıcı, 88 ilan (31 şehir), 280 birim, 27.749 rezervasyon, 13.349 gece, 13.147 yorum, 28.196 ödeme, 134.529 fiyat kalemi, 75.354 denetim kaydı; `schema_migrations` hariç; giriş tarihleri 16.12.2023 – 12.06.2027, yani 3 yıllık geçmiş + 180 gün ileri). Görünümler dökümde yoktur (`schema.sql` kurar). Hacim `config/app.php` içinde `demo_ek_ilan` (80), `demo_ek_musteri` (600), `demo_ek_ilan_sahibi` (40), `demo_gecmis_gun` (1095), `demo_gelecek_gun` (180) ile değişir; ilanlar zamanla yayına girer ve rezervasyonlar mevsimsellik gösterir. Senaryo kapsamı README "Senaryo rehberi"ndedir. Sentetik veri yalnızca MySQL deposunda üretilir; JSON deposu el yapımı veriyle kalır.

## 2. Tablolar ve normalizasyon

### 2.1 Şema özeti: 20 tablo + 3 görünüm + 1 yordam + 3 tetikleyici + 1 olay

| Migration | İçerik |
| --- | --- |
| `001_kullanicilar.sql` | `users`, `login_attempts`, `password_reset_tokens` |
| `002_ilanlar.sql` | `properties`, `bookable_units`, `amenities`, `property_amenities`, `photos`, `calendar_entries`, `price_rules`, `pricing_rules` |
| `003_rezervasyonlar.sql` | `reservations`, `reservation_nights`, `reservation_charges`, `payments` |
| `004_etkilesim.sql` | `reviews`, `favorites`, `notifications`, `complaints`, `audit_logs` |
| `005_gelismis.sql` | 3 görünüm, `sp_doluluk_gelir_raporu`, 3 tetikleyici, `ev_temizlik` olayı (tablo değil; bölüm 8) |
| `006_analiz_indeksleri.sql` | `ix_reservations_checkin` (indeks; bölüm 8.6) |

ER diyagramındaki 20 tablo 001–004'tedir; 005 ve 006 tablo/sütun eklemez.

Sütunlar, PK/FK/UK ve ENUM değerleri için tek kaynak ER diyagramıdır; burada tekrarlanmaz.

### 2.2 3NF

Tekrarlayan veriler (fotoğraf, olanak, gece, fiyat kalemi, favori) ara veya alt tablolara ayrıldığı için 1NF sağlanır. Bileşik anahtarlı tablolarda (`property_amenities`, `favorites`, `reservation_nights`) yalnızca anahtarın tamamına bağlı sütunlar bırakıldığından 2NF sağlanır. Müşteri, ilan, şehir gibi bilgiler tek tabloda tutulur, diğer tablolar FK ile bağlanır; geçişli bağımlılık kalmaz. Örneğin yorumun ilanı ayrı sütunda tutulmaz, `reviews ⋈ reservations ⋈ bookable_units` birleştirmesiyle bulunur (`MySqlReviewRepository.php:23-36`).

Tasarım belgesindeki (Bölüm 3, "Bilinçli iki istisna") iki bilinçli istisna:

1. `reservation_nights.unit_id`: kesin 3NF'ye göre fazlalıktır, ancak `UNIQUE (unit_id, night_date)` kısıtını veritabanının uygulayabilmesi için gerekir; bu kısıt çift rezervasyona karşı son savunmadır. Tutarsızlığı `(reservation_id, unit_id)` bileşik FK'si önler (`fk_nights_reservation`, hedef `uq_reservations_id_unit`).
2. `reservations.total_price`: kalem toplamından türetilebilir, ancak fiyat anlık görüntüsü olarak bilinçli saklanır (BR-16); testle kalemlerin toplamına eşitliği doğrulanır.

Ayrıntı ve gerekçe: [`docs/tasarim.md`](tasarim.md) "3NF" bölümü.

## 3. JOIN'li sorgu: doluluk ve gelir raporu (FR-30, BR-30)

Dosyalar:
- `database/sorgular/doluluk-gelir-raporu.sql` (istemcide denemek için `SET @baslangic, @bitis_haric, @ilan_sahibi` değişkenleriyle)
- `src/Repository/MySql/MySqlReservationRepository.php`, `reportRows()` (satır 194-215; aynı sorgu hazırlıklı ifadeyle, `?` parametreleriyle)

Ne yapar: verilen dönemle kesişen rezervasyonları (`check_in < dönem_sonu AND check_out > dönem_başı`, yarı açık aralık) seçer; her rezervasyon için tahsil edilmiş ödeme toplamını ve iadeyi hesaplar. İsteğe bağlı olarak yalnızca bir ilan sahibinin ilanlarına daraltır (`pr.owner_id = ?`, BR-08).

Birleştirilen tablolar:

| Birleştirme | Koşul | Neden |
| --- | --- | --- |
| `reservations r` (ana tablo) | | dönemle kesişen rezervasyonlar |
| `JOIN bookable_units u` | `u.id = r.unit_id` | rezervasyonun birimi |
| `JOIN properties pr` | `pr.id = u.property_id` | birimin ilanı ve ilan sahibi (`owner_id`) |
| `LEFT JOIN payments p` | `p.reservation_id = r.id` | ödemesi olmayan rezervasyon da listede kalsın |

`SUM(CASE WHEN p.status IN ('basarili','kismen_iade','iade_edildi') ...)` yalnızca tahsil edilmiş ödemeleri sayar; `GROUP BY` rezervasyon başınadır. `ReportService` ilan, birim, oda tipi ve ay kırılımlarını bu satırlardan hesaplar. SQL dosyasındaki ikinci sorgu, ilan bazında dolu gece, rezervasyon sayısı ve net geliri tek sorguda verir (BR-30 formülleri).

Başka JOIN'li sorgular: `MySqlReviewRepository.php:26-30` (`findForProperty`) ve `:41-48` (`ratingSummaries`).

## 4. İndeks gerekçesi tablosu

Kural: her indeksin ya bir sorgusu ya bir iş kuralı vardır. `FK` yazan satırlar, MySQL'in yabancı anahtar için zorunlu tuttuğu (veya aynı işi gören bir öndeki indeksin karşıladığı) indekslerdir. `Sorgu yok` yazanlar dürüstçe belirtilmiştir.

Dosya kısaltması: `Res` = `MySqlReservationRepository.php`.

| İndeks | Tablo | Sütunlar | Sorgu (dosya:satır) / iş kuralı | Gerekçe |
| --- | --- | --- | --- | --- |
| `uq_users_email` | users | `email` | `MySqlUserRepository.php:19` (`WHERE email = ?`); FR-01 (e-posta tekil) | giriş/kayıtta tek satır arama; aynı e-postayla ikinci kayıt engellenir |
| `PRIMARY` | login_attempts | `email` | `MySqlLoginAttemptRepository.php:15`, `:23` (ekle-veya-güncelle); NFR-15 | e-posta başına tek sayaç satırı; upsert PK çakışmasına dayanır |
| `uq_reset_token_hash` | password_reset_tokens | `token_hash` | `MySqlPasswordResetTokenRepository.php:20` (`WHERE token_hash = ?`) | bağlantıdaki jetonun karması tek satırı bulur; tekillik |
| `ix_reset_user` | password_reset_tokens | `user_id` | `MySqlPasswordResetTokenRepository.php:31` (`WHERE user_id = ? AND used_at IS NULL`); FK | kullanıcının açık jetonlarını geçersiz kılar; FK desteği |
| `ix_properties_owner` | properties | `owner_id` | `MySqlPropertyRepository.php:20` (`findByOwner`); `Res:207` (rapor `pr.owner_id = ?`); BR-08 | ilan sahibinin ilanları ve sahip bazlı rapor; FK desteği |
| `ix_properties_status_city` | properties | `status, city` | `MySqlPropertyRepository.php:25` (`findByStatus`; arama `PropertyService.php:100`) | aktif ilanları durum ve şehirle süzer (EXPLAIN 5.3) |
| `uq_units_property_name` | bookable_units | `property_id, name` | `MySqlBookableUnitRepository.php:19` (`WHERE property_id = ?`, soldaki sütun); iş kuralı: ilan içinde birim adı tekil | ilanın birimlerini getirir ve FK'yi karşılar; rapor JOIN'inde de kullanılır |
| `uq_amenities_name` | amenities | `name` | Sorgu yok; iş kuralı: aynı olanak iki kez eklenemez | tekillik kısıtı |
| `PRIMARY` + `ix_pa_amenity` | property_amenities | `(property_id, amenity_id)`; `amenity_id` | `MySqlPropertyRepository.php:46` (`WHERE property_id = ?`), `:56` (silme); `ix_pa_amenity` yalnızca FK | PK ilan bazlı okumayı karşılar; `ix_pa_amenity` ters yön FK'si |
| `uq_photos_file` | photos | `file_name` | Sorgu yok; iş kuralı: aynı dosya adı iki kayıtta olamaz (FR-46) | yükleme çakışmasına karşı tekillik |
| `ix_photos_property` | photos | `property_id, sort_order` | `MySqlPhotoRepository.php:19` (`WHERE property_id = ? ORDER BY sort_order, id`) | ilan fotoğrafları sıralı gelir, ayrı sıralama gerekmez |
| `uq_calendar_unit_date` | calendar_entries | `unit_id, date` | `MySqlCalendarRepository.php:19` (aralık), `:36` (`ON DUPLICATE KEY UPDATE`), `:41`, `:47`; BR-22 | birim-gün başına tek istisna; upsert bu kısıta dayanır |
| `ix_price_rules_property` | price_rules | `property_id` | `MySqlPriceRuleRepository.php:19`; FK | ilanın sezon kuralları |
| `ix_pricing_rules_property` | pricing_rules | `property_id` | `MySqlPricingRuleRepository.php:19`; FK | ilanın fiyat kuralları |
| `uq_reservations_no` | reservations | `reservation_no` | `Res:41` (`findByNumber`), `Res:51` (`numberExists`) | rezervasyon numarası tekil ve aranabilir |
| `uq_reservations_idempotency` | reservations | `idempotency_key` | `Res:46` (`findByIdempotencyKey`) | çift gönderimde aynı anahtarla ikinci kayıt oluşmaz (A4) |
| `uq_reservations_id_unit` | reservations | `id, unit_id` | Sorgu yok; `reservation_nights` bileşik FK hedefi | gecenin birimi ile rezervasyonun biriminin tutarlılığı |
| `ix_reservations_overlap` | reservations | `unit_id, status, check_in, check_out` | `Res:58` (`findOverlapping`); BR-11, BR-12, BR-04; rapor `Res:201-206` | çakışma sorgusunun ana indeksi (EXPLAIN 5.1); `unit_id` FK'sini de karşılar; rapor JOIN'inde kapsayıcı (covering) kullanılır |
| `ix_reservations_checkin` | reservations | `check_in, status, unit_id, customer_id` | `database/sorgular/analiz-musteri-segmenti.sql`, `analiz-iptal-ret-orani.sql`, `analiz-aylik-trend.sql` (`MySqlAnalyticsRepository`) | `check_in` aralığıyla başlayan analiz sorguları; 006'da eklendi, ayrıntı ve EXPLAIN bölüm 8.6'da (aylık trend için kazanç yok) |
| `ix_reservations_customer` | reservations | `customer_id` | `Res:68` (`findByCustomer`); FK | müşterinin rezervasyonları (EXPLAIN 5.6) |
| `ix_reservations_hold` | reservations | `status, expires_at` | `Res:86` (`findExpiredHolds`); BR-15 | süresi dolan bekletmeleri bulur (EXPLAIN 5.2) |
| `PRIMARY` | reservation_nights | `reservation_id, night_date` | `Res:158` (`releaseNights`), `Res:164` (`nightsOf`) | bir rezervasyonun geceleri; tekrarlı gece engellenir |
| `uq_nights_unit_night` | reservation_nights | `unit_id, night_date` | iş kuralı: aynı birimde aynı gece iki kez dolu olamaz (BR-11, BR-12); yazım `Res:110-131`, `MySqlDatabase.php:202-206` | çift rezervasyona karşı **son savunma** (EXPLAIN 5.4, bölüm 6) |
| `ix_nights_reservation_unit` | reservation_nights | `reservation_id, unit_id` | Sorgu yok; bileşik FK `fk_nights_reservation` | FK'nin kendi indeksi |
| `ix_charges_reservation` | reservation_charges | `reservation_id` | `Res:178` (`chargesOf`); FK | rezervasyonun fiyat kalemleri (BR-16) |
| `uq_payments_provider_ref` | payments | `provider_ref` | Sorgu yok; iş kuralı: aynı ödeme referansı iki kez işlenmez (FR-37) | simüle sağlayıcı referansı tekil |
| `ix_payments_reservation` | payments | `reservation_id` | `MySqlPaymentRepository.php:14`; rapor `Res:204` (`LEFT JOIN payments`); FK | rezervasyonun ödemeleri ve rapor birleştirmesi |
| `uq_reviews_reservation` | reviews | `reservation_id` | `MySqlReviewRepository.php:20`; BR-21 (rezervasyon başına en çok bir yorum); rapor/özet JOIN'leri `:28`, `:45` | tekillik ve JOIN'de `eq_ref` (EXPLAIN 5.6). Migration yorumu BR-22 yazıyor; SRS'de doğru kod BR-21'dir |
| `ix_reviews_customer` | reviews | `customer_id` | Sorgu yok; FK | FK indeksi |
| `PRIMARY` | favorites | `user_id, property_id` | `MySqlFavoriteRepository.php:14`, `:24`, `:29`; FR-31 | kullanıcı-ilan çifti tekil; kullanıcının favorileri |
| `ix_favorites_property` | favorites | `property_id` | Sorgu yok; FK | ters yön FK indeksi |
| `ix_notifications_user` | notifications | `user_id, is_read` | `MySqlNotificationRepository.php:24`, `:29` (okunmamış sayısı), `:36` (`markAllRead`) | rozet sayısı her sayfada istenir; `user_id` ve `is_read` birlikte süzer |
| `ix_complaints_status` | complaints | `status` | Sorgu yok: `MySqlComplaintRepository.php:19` süzgeçsiz tüm listeyi okur | yönetici panelinde duruma göre süzme için ayrıldı; şu an kullanılmıyor (bkz. Öneriler) |
| `ix_audit_entity` | audit_logs | `entity_type, entity_id` | Sorgu yok: `MySqlAuditLogRepository.php:19` süzgeçsiz okur; BR-10 (izlenebilirlik) | bir kaydın geçmişini sorgulamak için ayrıldı; şu an kullanılmıyor (bkz. Öneriler) |
| `ix_audit_created` | audit_logs | `created_at` | `MySqlAuditLogRepository.php:19` (`ORDER BY created_at DESC, id DESC`); yönetici günlük sayfası | tarihe göre sıralı liste |

PK'ler (her tablonun `id`'si) ve yalnızca FK için gereken indeksler tabloda yoksa `PRIMARY` ve FK indeksleriyle karşılanır. Her tablodaki `PRIMARY KEY (id)` `WHERE id = ?` aramalarının hepsini karşılar.

## 5. EXPLAIN çıktıları

Veri: `evotel_explain` veritabanı, `php bin/migrate.php --fresh --seed` ile kurulan örnek veri (54 rezervasyon, 25 gece, 8 ilan, 16 birim, 53 ödeme). MySQL 8.4.7, `mysql -t`. Sorgular repository kodundan alındı; `?` yerine örnek değer konuldu.

**Dürüst uyarı:** tablolar çok küçük olduğundan MySQL'in iyimser tahminleri (`rows`) küçüktür; asıl kanıt `key` sütunudur. Küçük tabloda `type=ALL` beklenebilirdi; bu denemelerde hiçbir sorguda `type=ALL` çıkmadı. Tek tam tarama niteliğinde olan durum 5.5'te (indeks taraması, `type=index`) açıklanmıştır.

### 5.1 Çakışma: `findOverlapping` (`Res:58`, BR-11/BR-12)

```
EXPLAIN SELECT * FROM reservations
WHERE unit_id = 1 AND status IN ('beklemede', 'onaylandi') AND check_in < '2026-12-10' AND check_out > '2026-12-05'
ORDER BY check_in, id;

| id | select_type | table        | type  | possible_keys                                | key                     | key_len | ref  | rows | filtered | Extra                                 |
|  1 | SIMPLE      | reservations | range | ix_reservations_overlap,ix_reservations_hold | ix_reservations_overlap | 8       | NULL |    2 |    33.33 | Using index condition; Using filesort |
```

Yorum: `type=range`, `key=ix_reservations_overlap`; `(unit_id, status)` öneki ile aralık taranır, `check_in/check_out` koşulları indeks içinde süzülür (`Using index condition`). `Using filesort` yalnızca birkaç satırı sıralar (`ORDER BY check_in, id`); satır sayısı bir birimin canlı rezervasyonlarıyla sınırlıdır, önemsizdir.

### 5.2 Süresi dolan bekletmeler: `findExpiredHolds` (`Res:86`, BR-15)

```
EXPLAIN SELECT * FROM reservations
WHERE status = 'beklemede' AND expires_at IS NOT NULL AND expires_at <= '2026-12-15 12:00:00' ORDER BY id;

| type  | possible_keys        | key                  | key_len | rows | filtered | Extra                                 |
| range | ix_reservations_hold | ix_reservations_hold | 7       |    1 |   100.00 | Using index condition; Using filesort |
```

Birim filtresiyle (`... AND unit_id = 1`):

```
| type | possible_keys                                | key                     | key_len | ref         | rows | filtered | Extra                       |
| ref  | ix_reservations_overlap,ix_reservations_hold | ix_reservations_overlap | 5       | const,const |    1 |    30.00 | Using where; Using filesort |
```

Yorum: birimsiz çağrıda `ix_reservations_hold (status, expires_at)` aralık taraması yapar. Birim verilince (`BookingConflictService.php:204`) optimizer `(unit_id, status)` önekiyle `ix_reservations_overlap`'i seçer; ikisi de indekslidir.

### 5.3 Arama / ilan listesi: `findByStatus` (`MySqlPropertyRepository.php:25`)

```
EXPLAIN SELECT * FROM properties WHERE status = 'aktif' ORDER BY id;

| type | possible_keys             | key                       | key_len | ref   | rows | filtered | Extra          |
| ref  | ix_properties_status_city | ix_properties_status_city | 1       | const |    8 |   100.00 | Using filesort |

EXPLAIN SELECT * FROM properties WHERE status = 'aktif' AND city = 'Antalya';

| type | possible_keys             | key                       | key_len | ref         | rows | filtered | Extra |
| ref  | ix_properties_status_city | ix_properties_status_city | 243     | const,const |    2 |   100.00 | NULL  |
```

(15.12.2026, WAMP MySQL 8.4.7, örnek veriyle: 8 aktif ilan.)

Yorum: `type=ref`, durum ve şehir indekste kullanılır (`key_len` 1, sonra 243). Şehir ile birlikte iki sütun da kullanılır. Not: ilan araması uygulamada şehir/tarih/kapasite süzgeçlerini `PropertyService.php:100` içinde PHP'de uygular; SQL'e yalnızca `status` süzgeci iner (bkz. Öneriler).

### 5.4 Gece UNIQUE kontrolü (`reservation_nights`, BR-11/BR-12)

```
EXPLAIN SELECT * FROM reservation_nights WHERE unit_id = 1 AND night_date = '2026-12-16';

| type  | possible_keys        | key                  | key_len | ref         | rows | filtered | Extra       |
| const | uq_nights_unit_night | uq_nights_unit_night | 7       | const,const |    1 |   100.00 | Using index |

EXPLAIN SELECT * FROM reservation_nights WHERE unit_id = 1 AND night_date >= '2026-12-01' AND night_date < '2026-12-10';

| type  | possible_keys                                   | key                  | key_len | rows | filtered | Extra                    |
| range | uq_nights_unit_night,ix_nights_reservation_unit | uq_nights_unit_night | 7       |    1 |   100.00 | Using where; Using index |
```

Yorum: tek gece `type=const` (tek satır, kısıtın indeksi), aralık `type=range`; ikisi de kapsayıcı indeks (`Using index`, tabloya gitmeden). `nightsOf` (`Res:164`) `PRIMARY` ile `type=ref` çalışır. Kısıtın gerçek çalıştığının kanıtı (işlem geri alındı):

```
INSERT INTO reservation_nights (reservation_id, unit_id, night_date) VALUES (19, 1, '2026-12-16');
ERROR 1062 (23000): Duplicate entry '1-2026-12-16' for key 'reservation_nights.uq_nights_unit_night'
```

### 5.5 Rapor JOIN'i: `reportRows` (`Res:194-215`, FR-30)

İlan sahibi filtresiyle (`pr.owner_id = 2`):

```
| table | type | possible_keys                  | key                     | key_len | ref                  | rows | filtered | Extra                                        |
| pr    | ref  | PRIMARY,ix_properties_owner    | ix_properties_owner     | 4       | const                |    3 | 100.00   | Using index; Using temporary; Using filesort |
| u     | ref  | PRIMARY,uq_units_property_name | uq_units_property_name  | 4       | evotel_explain.pr.id |    2 | 100.00   | Using index                                  |
| r     | ref  | ix_reservations_overlap        | ix_reservations_overlap | 4       | evotel_explain.u.id  |    3 |  11.11   | Using where; Using index                     |
| p     | ref  | ix_payments_reservation        | ix_payments_reservation | 4       | evotel_explain.r.id  |    1 | 100.00   | NULL                                         |
```

Tüm ilanlar (`ownerId = NULL`):

```
| table | type   | possible_keys                  | key                     | key_len | ref                          | rows | filtered | Extra                                                     |
| r     | index  | ix_reservations_overlap        | ix_reservations_overlap | 11      | NULL                         |   54 |    11.11 | Using where; Using index; Using temporary; Using filesort |
| u     | eq_ref | PRIMARY,uq_units_property_name | PRIMARY                 | 4       | evotel_explain.r.unit_id     |    1 |   100.00 | NULL                                                      |
| pr    | eq_ref | PRIMARY                        | PRIMARY                 | 4       | evotel_explain.u.property_id |    1 |   100.00 | Using index                                               |
| p     | ref    | ix_payments_reservation        | ix_payments_reservation | 4       | evotel_explain.r.id          |    1 |   100.00 | NULL                                                      |
```

Yorum: sahip filtresinde birleştirme `ilan -> birim -> rezervasyon -> ödeme` sırasıyla yalnızca indekslerle ilerler. Filtresiz durumda `r` için `type=index` görülür: bu, `ix_reservations_overlap` indeksinin **tamamının** taranmasıdır (54 satır). Nedeni: tarih koşulu (`check_in < ? AND check_out > ?`) `unit_id` öneki olmadan indekste aralık araması yapamaz; ana tablo yerine dar indeks taranır, tabloya gidilmez (`Using index`). 54 satırlık tabloda sorun değildir; `Using temporary; Using filesort` `GROUP BY` ve `ORDER BY` içindir. Büyük veride bu sorgu için öneri aşağıdadır.

### 5.6 Yorum JOIN'i ve diğerleri

```
EXPLAIN SELECT rv.* FROM reviews rv JOIN reservations r ON r.id = rv.reservation_id
JOIN bookable_units u ON u.id = r.unit_id WHERE u.property_id = 1;

| table | type   | key                     | key_len | ref                 | rows | Extra       |
| u     | ref    | uq_units_property_name  | 4       | const               |    5 | Using index |
| r     | ref    | ix_reservations_overlap | 4       | evotel_explain.u.id |    3 | Using index |
| rv    | eq_ref | uq_reviews_reservation  | 4       | evotel_explain.r.id |    1 | NULL        |
```

`lockUnit` (`Res:191`): `type=const`, `key=PRIMARY`, `Using index` (tek satır kilidi). `findByCustomer` (`Res:68`): `type=ref`, `key=ix_reservations_customer`.

### 5.7 Özet

Çalıştırılan hiçbir sorguda `type=ALL` yoktur. Tek geniş tarama, filtresiz raporda `type=index` (indeks taraması, 5.5) olarak yukarıda açıklanmıştır.

## 6. Eşzamanlılık

Aynı birim ve tarihe aynı anda gelen isteklerde çift rezervasyon üç katmanla engellenir.

1. **Koşullu UPDATE + etkilenen satır kontrolü.** `MySqlReservationRepository::updateStatusIf` (`Res:133-153`): `UPDATE reservations SET status = ?, ... WHERE id = ? AND status = ?` ve sonuç `rowCount() === 1` ile denetlenir. Durum bu arada değiştiyse etkilenen satır 0 olur, çağıran çakışma bildirir (iki onay/iptal yarışında yalnızca biri kazanır).
2. **İşlem + `SELECT ... FOR UPDATE`.** `lockUnit` (`Res:184-192`): `SELECT id FROM bookable_units WHERE id = ? FOR UPDATE`. Aynı birime ait işlemler sıraya girer; kilit COMMIT/ROLLBACK'e kadar tutulur. Yalnızca işlem içinde alınır (aksi halde `PersistenceException`). Çağrılar: `BookingConflictService.php:149` (rezervasyon), `AvailabilityService.php:131` (takvim kapatma). Kilit alındıktan sonra çakışma sorgusu (`findOverlapping`) çalışır, ardından `createWithNights` (`Res:110-131`) tek işlemde rezervasyon, kalemler ve geceleri yazar.
3. **UNIQUE(unit_id, night_date) son savunma.** Uygulama denetimleri atlansa bile `uq_nights_unit_night` ikinci yazımı reddeder; MySQL 1062 hatası `UniqueConstraintException`'a çevrilir (`MySqlDatabase.php:202-206`) ve işlem geri alınır.

Bağlantı ve işlem ayarları (`MySqlDatabase.php`):

| Ayar | Değer | Yer |
| --- | --- | --- |
| Kilit bekleme | `innodb_lock_wait_timeout = 5` sn (NFR-13) | `:51`, kurucu `:42` |
| Yalıtım düzeyi | `READ COMMITTED` (kilit sonrası okuma, kilidi bırakanın yazdıklarını görür) | `:52` |
| İşlem | `transaction()`: BEGIN, COMMIT, hata olursa ROLLBACK; iç içe çağrıda sayaçla tek işlem | `:157-191` |
| Yeniden deneme | kilit zaman aşımı (1205) veya kilitlenme (1213) olursa en çok 2 kez yeniden dener (toplam 3 çalıştırma), aralarında 20-80 ms rastgele bekleme; sonra `BusyException` | `:31`, `:41`, `:183-186`, `:222-229` |

Doğrulama: `tests/Concurrency/ParallelReservationTest.php`:
- `testT05FiftyParallelRequestsCreateExactlyOneReservation` (satır 76): 50 paralel istek, tam 1 rezervasyon, 49 çakışma, gece sayısı = gece kaydı.
- `testT05bWithAppChecksDisabledTheUniqueConstraintAloneAllowsOnlyOne` (satır 101): uygulama denetimi ve birim kilidi kapalı, yalnızca UNIQUE kısıtı tek kaydı korur.
- `testT06...` (satır 122): kısmi çakışmada biri kazanır, ardışık (çıkış günü = giriş günü) ikisi de alınır.
- `testCs07...` (satır 142): iptal ile yeni istek yarışı çift rezervasyon üretmez.
- `testT10...` (satır 231): eşzamanlı yazmalar depoyu bozmaz.

Ayrıca `tests/Integration/MySqlStorageTest.php` satır kilidini, kilit zaman aşımında yeniden denemeyi, UNIQUE ve CHECK kısıtlarını doğrular.

## 7. Öneriler (şema değişikliği ister; bu çalışmada uygulanmadı)

ER diyagramı bağlayıcı olduğu için tablo/sütun değişikliği önerilmez; yalnızca olası indeks değişiklikleri yazıldı. Hepsi yeni bir `00N_*.sql` migration'ı olurdu ve önce ana oturuma bildirilmelidir.

1. **Rapor sorgusu için `reservations(check_in, check_out)` indeksi.** `unit_id` olmadan dönem süzgeci kullanıldığında (5.5, filtresiz durum) indeksin tamamı taranır. Veri büyürse yararlı olur; 54 satırda gereksizdir. Güncelleme: `check_in` ile başlayan `ix_reservations_checkin` analiz sorguları için 006'da eklendi (bölüm 8.6); `reportRows()` için ayrıca ölçülmedi.
2. **Kullanılmayan indeksler.** `ix_complaints_status` ve `ix_audit_entity` için kodda sorgu yoktur. Ya yönetici panelinde durum/varlık süzgeci eklenerek kullanılmalı ya da gerekçesiz indeks olarak kaldırılmalıdır.
3. **İlan aramasının SQL'e indirilmesi.** Şehir, kapasite ve tarih süzgeçleri şu an PHP'de uygulanıyor (`PropertyService.php:100`); `ix_properties_status_city` yalnızca `status` için işe yarıyor. Süzgeçler SQL'e indirilirse mevcut indeks şehir için de kullanılır.
4. **Migration yorumu.** `uq_reviews_reservation` satırındaki "BR-22" yorumu yanlış; SRS'de rezervasyon başına tek yorum BR-21'dir (BR-22 kapalı geceler). Yorum yeni migration ile değil, belge düzeltmesiyle ele alınmalı (mevcut migration düzenlenmez). Aynı türden diğer yanlış atıflar: `calendar_entries` migration yorumunda FR-25 yazıyor, doğrusu FR-22; `pricing_rules` yorumunda FR-29 yazıyor, doğrusu FR-14 ve FR-43; `audit_logs` yorumunda FR-44 yazıyor, doğrusu FR-41. Bunlar da migration düzenlenmeden belge düzeltmesiyle izlenir.

## 8. Gelişmiş SQL nesneleri ve analiz indeksleri (`005_gelismis.sql`, `006_analiz_indeksleri.sql`)

Bu bölüm ER diyagramındaki 20 tabloya **dokunmaz**: tablo veya sütun eklenmedi. Yalnızca tabloların üstünde görünüm (VIEW), saklı yordam, tetikleyici ve olay tanımlanır. Dosya `DELIMITER $$` ... `DELIMITER ;` biçimindedir; `mysql` istemcisi ve phpMyAdmin bunu doğrudan okur, `bin/migrate.php` (`Migrator::splitStatements`) DELIMITER satırlarını sunucuya göndermeden aynı biçimde böler. `database/schema.sql` bu dosyayı birleşik olarak içerir; `ornek-veri.sql` içe aktarılırken tetikleyicilere takılmaz (yalnızca `INSERT` vardır; tetikleyiciler `BEFORE UPDATE`/`BEFORE DELETE`'tir).

Görünümler `information_schema.TABLES` içinde `TABLE_TYPE = 'VIEW'` görünür; ER testleri ve `Migrator` yalnızca `BASE TABLE` sayar/boşaltır/siler. `Migrator::fresh()` görünüm, yordam ve olayları da siler.

### 8.1 Görünümler (yalnızca SELECT, veri kopyalamaz)

| Görünüm | Ne sunar | Sütunlar |
| --- | --- | --- |
| `v_rezervasyon_detay` | `reservations` + `bookable_units` + `properties` + `users` (4 tablo `JOIN`); her rezervasyon tam bir satır | `reservation_id, reservation_no, status, check_in, check_out, nights, guest_count, total_price, refund_amount, cancellation_policy, created_at, unit_id, unit_name, room_type, property_id, property_name, city, owner_id, customer_id, customer_name` |
| `v_odeme_ozet` | Rezervasyon başına tahsilat; `LEFT JOIN payments` olduğundan ödemesiz rezervasyon 0 görünür. Yalnızca `basarili`, `kismen_iade`, `iade_edildi` ödemeler sayılır (BR-30 ile aynı tanım) | `reservation_id, reservation_no, reservation_status, total_price, payment_count, paid_amount, refunded_amount, net_amount` |
| `v_ilan_ozet` | İlan başına birim sayısı, rezervasyon sayısı (tüm durumlar), yayındaki yorum sayısı ve ortalaması, toplam net gelir. **Dönemsizdir**; `total_revenue`, BR-30 net gelir formülünün (tahsil edilen ödeme - iade) tüm zamanlar karşılığıdır. Dönemli rapor için `sp_doluluk_gelir_raporu` kullanılır. Alt sorgular ilan başına gruplandığından `JOIN` satır çoğaltmaz | `property_id, property_name, city, owner_id, property_status, unit_count, reservation_count, review_count, avg_rating, total_revenue` |

`total_price` gibi türetilmiş veri bu görünümlerde saklanmaz, sorgulanınca hesaplanır (3NF korunur). Görünümler uygulama kodundan kullanılmaz; ders teslimi, yönetici sorguları ve elle inceleme içindir (uygulamanın kendi raporu `reportRows()` kalır).

EXPLAIN (önceki 10.098 rezervasyonlu örnek veri, `ANALYZE TABLE` sonrası; güncel hacim 27.749, erişim yolları indeksler değişmediği için aynıdır ama yeniden ölçülmedi): `SELECT * FROM v_rezervasyon_detay WHERE reservation_no = ?` dört tabloda da `const` erişim kullanır (`uq_reservations_no`, sonra `PRIMARY` anahtarları); `SELECT * FROM v_odeme_ozet WHERE reservation_id = ?` `r` için `PRIMARY` (`const`), `p` için `ix_payments_reservation` (`ref`) kullanır. `v_ilan_ozet` tüm ilanları özetler (ilan sayısı kadar satır, birkaç alt sorgu); tam tablo taraması burada bilinçlidir.

### 8.2 Saklı yordam `sp_doluluk_gelir_raporu(IN p_baslangic DATE, IN p_bitis DATE, IN p_ilan_sahibi INT UNSIGNED)`

`database/sorgular/doluluk-gelir-raporu.sql` ile **aynı iki sonuç kümesini** döndürür: (1) rezervasyon başına `odenen` ve `iade`, (2) ilan başına `rezervasyon`, `dolu_gece`, `net_gelir`. Dönem yarı açıktır `[p_baslangic, p_bitis)`; `p_ilan_sahibi` NULL ise tüm ilanlar. `p_bitis <= p_baslangic` veya NULL tarih `SIGNAL SQLSTATE '45000'` ile reddedilir. Örnek: `CALL sp_doluluk_gelir_raporu('2026-11-01', '2026-12-01', NULL);`. Birinci küme `MySqlReservationRepository::reportRows()` ile aynı satırlardır; `MySqlAdvancedObjectsTest` iki karşılaştırmayı da yapar (yordam = `reportRows`, yordam = SQL dosyası). Önceki 10.098 rezervasyonlu veride yaklaşık 0,5 sn sürdü (27.749 rezervasyonluk güncel veride yeniden ölçülmedi).

### 8.3 Tetikleyiciler (ek güvenlik ağı; uygulamanın normal akışında tetiklenmez)

CLAUDE.md 2. bölümdeki üç katmanlı korumanın (uygulama kuralı, transaction + satır kilidi, `UNIQUE`) yerine geçmez, onu tamamlar. Uygulama kuralının kopyası değildir; uygulamayı atlayan doğrudan SQL de aynı kuralda reddedilir. Kesin engel de değildir: aşağıda belirtilen koşullarda atlanabilir. İhlalde hata kodu 1644 (SQLSTATE 45000) döner.

| Tetikleyici | Olay | Koruduğu kural |
| --- | --- | --- |
| `trg_reservations_bu_durum` | `BEFORE UPDATE ON reservations` | Durum makinesi (CLAUDE.md 5. bölüm): `beklemede` -> `onaylandi`, `reddedildi`, `iptal_edildi`, `suresi_doldu`; `onaylandi` -> `iptal_edildi`, `tamamlandi`. Son durumlardan (`iptal_edildi`, `reddedildi`, `suresi_doldu`, `tamamlandi`) çıkış ve tabloda olmayan geçiş reddedilir. Durumu değiştirmeyen güncelleme serbesttir (bilinçli karar: uygulama `cancelled_at`, `refund_amount` gibi iptal/iade alanlarını durum geçişiyle **birlikte** yazar; aynı durumda kalan güncellemeler, ör. `updated_at` veya iade alanı düzeltmesi, engellenmez. Bu tetikleyici yalnızca durumun kendisini korur, alanların tutarlılığını değil) |
| `trg_reservations_bu_fiyat` | `BEFORE UPDATE ON reservations` | BR-16: `total_price` fiyat anlık görüntüsüdür, değiştirilemez (NULL-güvenli `<=>` karşılaştırması) |
| `trg_properties_bd_silme` | `BEFORE DELETE ON properties` | İlanlar fiziksel silinmez (`kaldirildi`). **Kazara fiziksel silmeye karşı koruma**dır, son savunma değildir: `FOREIGN_KEY_CHECKS = 0` iken veya silme bir `CASCADE` zinciriyle (ör. `owner_id` üzerinden kullanıcı silme) tetiklenirse atlanır. Bakım işlemleri (`Migrator::truncateAll()`, `MySqlDataSnapshot::importTables()` yedek geri yükleme, içe aktarma) `FOREIGN_KEY_CHECKS = 0` ile çalıştığı için tetikleyici yalnızca denetim **açıkken** (`@@SESSION.foreign_key_checks = 1`, normal oturum) reddeder. Bu yüzden `src/` içinde değişiklik gerekmedi |

`payments` için tetikleyici **eklenmedi**: `refund_amount` 0..`amount` sınırı `ck_payments_money` CHECK kısıtıyla zaten veritabanında korunuyor (003). Not: `SET FOREIGN_KEY_CHECKS = 0` yapabilen bir yönetici ilan silebilir; bu kasıtlı bakım kapısıdır, uygulama bu ayarı yalnızca yukarıdaki bakım işlemlerinde kullanır. İkili günlük (binary log) açık sunucuda tetikleyici oluşturmak `SUPER` veya `log_bin_trust_function_creators = 1` ister; ders ortamındaki `root` bunu karşılar.

### 8.4 Olay `ev_temizlik` (günde bir)

`ON SCHEDULE EVERY 1 DAY`: (1) `password_reset_tokens` içinden süresi geçmiş (`expires_at < NOW()`) **veya** kullanılmış (`used_at IS NOT NULL`) jetonları, (2) `login_attempts` içinden kilidi 1 günden fazla önce bitmiş (`locked_until < NOW() - INTERVAL 1 DAY`) satırları siler. Kilitsiz (`locked_until IS NULL`) deneme sayaçları silinmez, çünkü `AuthService` sayacı kaldığı yerden sürdürür; kilidi bitmiş satırlar ise zaten sıfırdan sayılır. Rezervasyon durumlarına **dokunmaz** (denetim kaydı, bildirim ve iade uygulamadadır; `php bin/gorev.php` yapar).

`NOW()` **sunucunun** saat dilimini kullanır (uygulama Europe/Istanbul ile çalışır; ikisi farklıysa eşikler saat farkı kadar kayar). Eşikler (süresi geçmiş jeton, 1 günlük kilit) bu farktan etkilenmeyecek kadar gevşektir.

**Test veritabanında olay kapalıdır.** Testler `FrozenClock` ile 2026-11-01'e ait jeton ve kilit satırları yazar; olay gerçek `NOW()` ile çalışsaydı bunları silebilirdi. Bu yüzden `tests/Support/AppTestCase::disableCleanupEvent()` adı `_test` ile biten veritabanlarında her `Migrator::fresh()` sonrası `ALTER EVENT ev_temizlik DISABLE` uygular. `MySqlAdvancedObjectsTest` olayın varlığını, günlük zamanlamasını ve gövdesini denetler (test veritabanında `DISABLED` bekler; gövde elle çalıştırılır); `ENABLED` durumu `MySqlSchemaErTest::testCleanupEventIsEnabledInFreshSqlFileDatabase` ile `schema.sql`'den kurulan taze veritabanında doğrulanır.

Olaylar yalnızca zamanlayıcı açıkken çalışır: `SHOW VARIABLES LIKE 'event_scheduler'` değeri `ON` olmalıdır (`SET GLOBAL event_scheduler = ON;` veya `my.ini` içinde `event_scheduler=ON`). Kapalıysa olay tanımlı kalır ama çalışmaz; uygulama bu yüzden bozulmaz (yalnızca eski satırlar birikir). Testler zamanlayıcıyı beklemez: olay tanımının varlığı ve gövdesindeki iki `DELETE` elle çalıştırılarak doğru satırların silindiği doğrulanır.

### 8.5 Test kapsamı

`tests/Integration/MySql/MySqlAdvancedObjectsTest.php` (`#[Group('mysql')]`; VT-02, VT-03, VT-05, VT-08, FR-15, BR-12, BR-16, BR-30, FR-30): görünüm içerikleri ve sayımları, yordam = `reportRows()` ve yordam = SQL dosyası, geçersiz dönem, her tetikleyici için doğrudan SQL ihlalinin reddi ve izinli güncellemenin geçmesi, olay tanımı ve gövdesi, `fresh()` sonrası nesneler. `tests/Integration/MySql/MigratorSplitTest.php`: DELIMITER bölücüsü ve 001-004'ün eski bölücüyle aynı komutları üretmesi. `MySqlSchemaErTest`: `schema.sql` (DELIMITER'lı) içe aktarılır, `005_` kaydı denetlenir.

### 8.6 Analiz indeksleri (`database/migrations/006_analiz_indeksleri.sql`)

Yönetici analizi sorguları (`database/sorgular/analiz-*.sql`, `MySqlAnalyticsRepository`) "girişi `[başlangıç, bitiş)` aralığında olan rezervasyonlar" üzerinden çalışır. `reservations` üzerinde `check_in` ile **başlayan** indeks yoktu: `ix_reservations_overlap` `unit_id` ile başladığı için tarih aralığına yaramaz, `ix_reservations_customer` ise tarihe hiç bakmaz. 006 tek bir ek indeks ekler (ER diyagramına dokunmaz: tablo, sütun, PK/FK/UK, ENUM değişmedi):

| İndeks | Tablo | Sütunlar | Hangi sorgu | Gerekçe |
| --- | --- | --- | --- | --- |
| `ix_reservations_checkin` | reservations | `check_in, status, unit_id, customer_id` | `analiz-musteri-segmenti.sql` (`WHERE r.check_in >= … AND r.check_in < …`, `status`, `customer_id`), `analiz-iptal-ret-orani.sql` (aynı aralık + `status`, `unit_id`), `analiz-aylik-trend.sql` (ay başına `check_in` aralığı) | Aralık sütunu başta; `status`, `unit_id`, `customer_id` sütunları sorguların okuduğu tüm `reservations` sütunlarını kapsar (InnoDB ikincil indeksi `id`'yi de taşır), böylece tabloya dönülmez (`Using index`) |

EXPLAIN, ~27,7 bin rezervasyonlu tam hacim veride (`php bin/migrate.php --fresh --seed`; dönem 2026-11-01 .. 2026-12-01), 006'dan önce ve sonra (`reservations` satırı):

| Sorgu | Önce | Sonra |
| --- | --- | --- |
| müşteri segmenti | `type=ALL`, `key=NULL`, rows 26.863, `Using where; Using temporary` | `type=range`, `key=ix_reservations_checkin`, rows 726, `Using where; Using index; Using temporary` |
| iptal / ret oranı | `type=index`, `key=ix_reservations_overlap` (tüm indeks), rows 26.863 | `type=range`, `key=ix_reservations_checkin`, rows 726, `Using index` |
| şehir performansı | `ref` `ix_reservations_overlap` (`unit_id`) | değişmedi (`unit_id` ile birleştirme; yeni indeks seçilmez) |
| aylık trend | `type=index` `ix_reservations_overlap` + hash join, rows 26.863 | 006 ilk eklendiğinde (eski, ay başına birleştirmeli sorgu): `type=ALL` + `Range checked for each record (index map: 0x80)`: her ay için yeni indekste aralık taranır |
| aylık trend (tek aralık taramasıyla yeniden yazılmış sorgu, 15.12.2026) | — | `type=range`, `possible_keys=ix_reservations_overlap,ix_reservations_checkin`, `key=ix_reservations_checkin`, `key_len=3`, rows 13.824, filtered 100,00, `Using where; Using index; Using temporary` |

Ölçülen süre (5 çalıştırmanın ortancası, `SELECT` sonucu tümüyle okunur): müşteri segmenti 97 -> 89 ms, iptal/ret 10 -> 3 ms, şehir 100 -> 97 ms, **aylık trend 138 -> 213 ms (kötüleşti)**. Müşteri segmentinde satır sayısı 37 kat azalır ama süre az değişir, çünkü sorgunun asıl maliyeti `payments` alt sorgusunun (tüm ödemeler, `ix_payments_reservation` taraması) bir kez hesaplanmasıdır; indeksin kazancı veri büyüdükçe artar (tarama dönemle orantılı olur, tüm tabloyla değil). Aylık trendde iyileşme yok: optimize edici 12 ay için 12 ayrı aralık denetimi seçer ve bu, tek bir hash join'den yavaştır. Çözüm indeksi kaldırmak değil, sorguyu ay başına birleştirme yerine tek aralık taraması (`WHERE check_in >= ilk_ay AND check_in < son_ay` + aya göre `GROUP BY`) yapacak biçimde yazmaktır; sorgu sonradan tek aralık taramasıyla güncellendi (`database/sorgular/analiz-aylik-trend.sql`: `WHERE check_in >= ilk_ay AND check_in < son_ay` + aya göre `GROUP BY`, tarama `ix_reservations_checkin` ile yapılır).

**Yeniden yazılan aylık trend sorgusunun ölçümü (15.12.2026, sıfırdan kurulan tam hacim veri):** EXPLAIN yukarıdaki son satırdadır: tek `range` taraması, `ix_reservations_checkin` (kapsayan indeks, `Using index`), rows 13.824 (eski planın 26.863 satırlık taramasının yaklaşık yarısı); `Using temporary` aya göre `GROUP BY` içindir. Süre, 5 çalıştırmanın medyanı **147,3 ms** (ölçümler: 126,8 / 128,2 / 147,3 / 148,2 / 153,1 ms). Karşılaştırma: 006'nın ilk halindeki 213 ms'den düşüktür, 006 öncesi 138 ms'ye yakındır (ölçümler aynı makinede ve aynı koşulda alınmadığı için kesin kıyas değildir). Böylece "aylık trendi yavaşlatır" sorunu 12 ayrı aralık denetiminin kalkmasıyla giderilmiştir.

Yazma maliyeti: indeks `reservations` tablosunda ~1,5 MB (tablo verisi ~5,6 MB; `reservations` indeksleri toplamı 10,5 MB -> 12,1 MB) tutar. Her rezervasyon eklemesi bir indeks girdisi daha yazar; `status` indekste olduğu için her durum güncellemesi (`updateStatusIf`) de o girdiyi taşır. Rezervasyon yazımı kilit altında birim başına tek satır olduğundan ve indeks sayfaları `check_in` sırasına yakın büyüdüğünden bu maliyet, çakışma kontrolü ve `reservation_nights` yazımının yanında küçüktür.

### 8.7 Yönetici analiz sorguları

Yönetici raporu ekranı (`/yonetim/rapor`) dört analiz gösterir; SQL'leri `database/sorgular/analiz-*.sql` dosyalarındadır ve `MySqlAnalyticsRepository` aynı sorguları `?` parametreleriyle çalıştırır (JSON deposunda aynı sonucu `JsonAnalyticsRepository` bellekte üretir; eşitlik `AnalyticsRepositoryTest` ve `MySqlAnalyticsTest` ile doğrulanır). Yüzde ve oran hesabı iş kuralıdır, SQL'de değil `AnalyticsService`'tedir.

| Analiz | Dosya | Pencere fonksiyonu / yöntem |
| --- | --- | --- |
| Şehir performansı | `analiz-sehir-performansi.sql` | `RANK() OVER (ORDER BY net_gelir DESC)` |
| Aylık trend | `analiz-aylik-trend.sql` | `LAG(net_gelir) OVER (ORDER BY ay)`, rezervasyonsuz aylar da gelir |
| İptal / ret oranı | `analiz-iptal-ret-orani.sql` | ilan başına durum sayıları; oran serviste |
| Müşteri segmenti | `analiz-musteri-segmenti.sql` | `NTILE(4) OVER (ORDER BY harcama DESC, musteri_id)` |

Ayarlar `config/app.php` içindedir: `analiz_min_rezervasyon` (3), `analiz_ilk_n` (10), `analiz_trend_ay` (12). Her sorgunun indeks kullanımı dosya başındaki yorumda ve bölüm 8.6'daki EXPLAIN tablosundadır; burada tekrarlanmaz. Not: SQL dosyalarındaki "öneri: `ix_reservations_checkin`" yorumları 006 öncesine aittir, indeks artık vardır.
