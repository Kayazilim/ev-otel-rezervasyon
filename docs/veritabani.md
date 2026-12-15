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
| 5 | Örnek veri: `src/Seed/DemoSeeder.php` + `src/Seed/SyntheticDataSeeder.php` (`bin/seed.php`) veya `database/ornek-veri.sql` | El yapımı demo verisi + sabit tohumlu sentetik veri |

Sıra yabancı anahtarlardan gelir: her migration yalnızca önceki dosyalarda oluşturulmuş tablolara bağlanır. `bin/migrate.php` 1–4'ü dosya adı sırasıyla bir kez uygular (`--seed` ile 5'i de çalıştırır); `database/schema.sql` 1–4'ün aynı sırayla birleştirilmiş kopyasıdır. Şemanın ER diyagramıyla uyumu `tests/Integration/MySql/MySqlSchemaErTest.php` ile her MySQL test koşusunda denetlenir (diyagram `docs/tasarim.md`'den okunur).

`database/schema.sql`, `database/migrations/001-004` dosyalarının sırayla birleştirilmiş halidir ve `evotel` veritabanını kendisi oluşturur. Migration'lar `schema_migrations` tablosunda izlenir (bu tablo ER'in parçası değil, kurulum aracının defteridir). Şema değişikliği her zaman yeni bir `00N_*.sql` dosyasıyla yapılır; mevcut migration düzenlenmez.

Not: Örnek veri iki yoldan yüklenir: `composer migrate:fresh` (PHP `DemoSeeder`, tarihler bugüne göre) veya `database/ornek-veri.sql` (aynı seeder'ın 15.12.2026 tarihli `mysqldump` çıktısı, yaklaşık 11 MB: el yapımı demo verisi + `SyntheticDataSeeder`'ın sabit tohumlu sentetik verisi; 215 kullanıcı, 68 ilan, 230 birim, 10.098 rezervasyon, 8.456 gece, 3.900 yorum, 10.230 ödeme, 26.152 denetim kaydı; `schema_migrations` hariç). Senaryo kapsamı README "Senaryo rehberi"ndedir. Sentetik veri yalnızca MySQL deposunda üretilir; JSON deposu el yapımı veriyle kalır.

## 2. Tablolar ve normalizasyon

### 2.1 20 tablo

| Migration | Tablolar |
| --- | --- |
| `001_kullanicilar.sql` | `users`, `login_attempts`, `password_reset_tokens` |
| `002_ilanlar.sql` | `properties`, `bookable_units`, `amenities`, `property_amenities`, `photos`, `calendar_entries`, `price_rules`, `pricing_rules` |
| `003_rezervasyonlar.sql` | `reservations`, `reservation_nights`, `reservation_charges`, `payments` |
| `004_etkilesim.sql` | `reviews`, `favorites`, `notifications`, `complaints`, `audit_logs` |

Sütunlar, PK/FK/UK ve ENUM değerleri için tek kaynak ER diyagramıdır; burada tekrarlanmaz.

### 2.2 3NF

Tekrarlayan veriler (fotoğraf, olanak, gece, fiyat kalemi, favori) ara veya alt tablolara ayrıldığı için 1NF sağlanır. Bileşik anahtarlı tablolarda (`property_amenities`, `favorites`, `reservation_nights`) yalnızca anahtarın tamamına bağlı sütunlar bırakıldığından 2NF sağlanır. Müşteri, ilan, şehir gibi bilgiler tek tabloda tutulur, diğer tablolar FK ile bağlanır; geçişli bağımlılık kalmaz. Örneğin yorumun ilanı ayrı sütunda tutulmaz, `reviews ⋈ reservations ⋈ bookable_units` birleştirmesiyle bulunur (`MySqlReviewRepository.php:23-36`).

Tasarım belgesindeki (Bölüm 13, "Bilinçli iki istisna") iki bilinçli istisna:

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
| `ix_properties_status_city` | properties | `status, city` | `MySqlPropertyRepository.php:25` (`findByStatus`; arama `PropertyService.php:100`) | aktif ilanları durum ve şehirle süzer (EXPLAIN 4.3) |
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
| `ix_reservations_overlap` | reservations | `unit_id, status, check_in, check_out` | `Res:58` (`findOverlapping`); BR-11, BR-12, BR-04; rapor `Res:201-206` | çakışma sorgusunun ana indeksi (EXPLAIN 4.1); `unit_id` FK'sini de karşılar; rapor JOIN'inde kapsayıcı (covering) kullanılır |
| `ix_reservations_customer` | reservations | `customer_id` | `Res:68` (`findByCustomer`); FK | müşterinin rezervasyonları (EXPLAIN 4.7) |
| `ix_reservations_hold` | reservations | `status, expires_at` | `Res:86` (`findExpiredHolds`); BR-15 | süresi dolan bekletmeleri bulur (EXPLAIN 4.2) |
| `PRIMARY` | reservation_nights | `reservation_id, night_date` | `Res:158` (`releaseNights`), `Res:164` (`nightsOf`) | bir rezervasyonun geceleri; tekrarlı gece engellenir |
| `uq_nights_unit_night` | reservation_nights | `unit_id, night_date` | iş kuralı: aynı birimde aynı gece iki kez dolu olamaz (BR-11, BR-12); yazım `Res:110-131`, `MySqlDatabase.php:202-206` | çift rezervasyona karşı **son savunma** (EXPLAIN 4.4, bölüm 6) |
| `ix_nights_reservation_unit` | reservation_nights | `reservation_id, unit_id` | Sorgu yok; bileşik FK `fk_nights_reservation` | FK'nin kendi indeksi |
| `ix_charges_reservation` | reservation_charges | `reservation_id` | `Res:178` (`chargesOf`); FK | rezervasyonun fiyat kalemleri (BR-16) |
| `uq_payments_provider_ref` | payments | `provider_ref` | Sorgu yok; iş kuralı: aynı ödeme referansı iki kez işlenmez (FR-37) | simüle sağlayıcı referansı tekil |
| `ix_payments_reservation` | payments | `reservation_id` | `MySqlPaymentRepository.php:14`; rapor `Res:204` (`LEFT JOIN payments`); FK | rezervasyonun ödemeleri ve rapor birleştirmesi |
| `uq_reviews_reservation` | reviews | `reservation_id` | `MySqlReviewRepository.php:20`; BR-21 (rezervasyon başına en çok bir yorum); rapor/özet JOIN'leri `:28`, `:45` | tekillik ve JOIN'de `eq_ref` (EXPLAIN 4.6). Migration yorumu BR-22 yazıyor; SRS'de doğru kod BR-21'dir |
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

1. **Rapor sorgusu için `reservations(check_in, check_out)` indeksi.** `unit_id` olmadan dönem süzgeci kullanıldığında (5.5, filtresiz durum) indeksin tamamı taranır. Veri büyürse yararlı olur; 54 satırda gereksizdir.
2. **Kullanılmayan indeksler.** `ix_complaints_status` ve `ix_audit_entity` için kodda sorgu yoktur. Ya yönetici panelinde durum/varlık süzgeci eklenerek kullanılmalı ya da gerekçesiz indeks olarak kaldırılmalıdır.
3. **İlan aramasının SQL'e indirilmesi.** Şehir, kapasite ve tarih süzgeçleri şu an PHP'de uygulanıyor (`PropertyService.php:100`); `ix_properties_status_city` yalnızca `status` için işe yarıyor. Süzgeçler SQL'e indirilirse mevcut indeks şehir için de kullanılır.
4. **Migration yorumu.** `uq_reviews_reservation` satırındaki "BR-22" yorumu yanlış; SRS'de rezervasyon başına tek yorum BR-21'dir (BR-22 kapalı geceler). Yorum yeni migration ile değil, belge düzeltmesiyle ele alınmalı (mevcut migration düzenlenmez).
