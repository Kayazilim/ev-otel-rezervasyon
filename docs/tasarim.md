# Tasarım Dokümanı: Otel / Kiralık Ev Rezervasyon Sistemi

> Gereksinimler: [docs/srs.md](srs.md) (SRS v2.4). Bu belgedeki sınıf ve tablo adları, Aşama 2 ve Aşama 3'te yazılan kodla (`src/`) ve SRS Bölüm 4.7 ile birebir aynıdır. Gereksinim–test eşlemesi koddan üretilir: [docs/izlenebilirlik.md](izlenebilirlik.md).

## 1. Mimari

Her istek aynı yoldan geçer: `public/index.php` → Router → Controller → Service → Repository. Her katmanın tek bir görevi vardır ve bir katman yalnızca altındaki katmanı çağırır.

| Katman | Görevi | Asla yapmaz | Otel rezervasyon örneği |
|---|---|---|---|
| Router | Adrese göre hangi controller metodunun çalışacağını seçer, rotanın erişim kuralını taşır | İş kuralı içermez | `POST /rezervasyon` → `ReservationController::store` (`config/routes.php`) |
| Controller | `$_POST/$_GET` verisini alır, servisi çağırır, görünümü seçer | SQL yazmaz, hesap yapmaz | `ReservationController` |
| Service | İş kuralları ve çekirdek algoritma | `$_POST` okumaz, HTML üretmez | `BookingConflictService::assertAvailable` (çakışma), `PricingService::quote` (gecelik döküm), `RefundService::quoteCustomerCancellation` (iade) |
| Repository | Veriyi okur ve yazar | İş kuralı içermez | `ReservationRepositoryInterface` → `JsonReservationRepository` (Aşama 2) / `MySqlReservationRepository` (Aşama 3) |
| Model | Veriyi taşıyan sade sınıf | Veritabanına erişmez | `Reservation`, `BookableUnit`, `Property` |
| View | HTML gösterir, çıktıyı kaçışlar (`e()`) | Hesap yapmaz, veri çekmez | `views/reservation/preview.php` |

**Çekirdek problem:** Tarih çakışması ve çift rezervasyonun önlenmesi (`BookingConflictService`), sezonluk dinamik fiyat (`PricingService`, Strategy deseni), iptal/iade hesabı (`RefundService`, Strategy deseni) ve rezervasyon yaşam döngüsü (`ReservationStateMachine`, State deseni).

### Klasör yapısı

```
ev-otel-rezervasyon/
├── public/              index.php (ön denetleyici), assets/app.css
├── config/              app.php (tüm sayısal ayarlar), routes.php (adres → controller + yetki)
├── bin/                 seed.php (örnek veri), gorev.php (zamanlanmış görev + günlük yedek),
│                        migrate.php (MySQL şeması), yedek.php (NFR-09), izlenebilirlik.php,
│                        izlenebilirlik-mysql.php, kural-boz.php (kural bozma deneyi),
│                        eposta-dene.php (SMTP ayarını dener)
├── src/
│   ├── Router.php
│   ├── Core/            Kernel, Container, Request, Response, Session, Csrf, Auth, View
│   ├── Controller/      Home, Auth, Property, Reservation, Review, Profile,
│   │                    Complaint, Host, Admin, Api (JSON uç noktası), Mailbox (geliştirme posta kutusu)
│   ├── Service/         BookingConflict, Availability, Reservation, ReservationStateMachine,
│   │   │                Pricing, PriceRule, Refund, Payment, Property, Auth, User,
│   │   │                Favorite, Review, Notification, Complaint, Report, Photo,
│   │   │                Audit, ScheduledTask, ConsistencyAudit, Analytics (FR-47), Backup (NFR-09)
│   │   ├── Pricing/     PricingStrategyInterface, BaseRate, Seasonal, Weekend,
│   │   │                LongStayDiscount stratejileri, PriceQuote
│   │   ├── Refund/      CancellationPolicyInterface, Flexible, Moderate, Strict
│   │   ├── State/       ReservationState ve 6 durum sınıfı
│   │   ├── Dto/         ekran ve istek veri taşıyıcıları
│   │   └── Mail/        MailerInterface; FileMailer + FileMailbox (simüle), SmtpMailer (isteğe bağlı gerçek gönderim)
│   ├── Repository/
│   │   ├── *RepositoryInterface.php, TransactionManagerInterface.php
│   │   ├── Json/        (Aşama 2) JsonDatabase, JsonSchema, JsonTransactionManager + 17 depo sınıfı + JsonAnalyticsRepository + JsonDataSnapshot
│   │   └── MySql/       (Aşama 3) MySqlDatabase (PDO), Migrator, 17 depo sınıfı, MySqlAnalyticsRepository, MySqlDataSnapshot
│   ├── Model/           User, Property, BookableUnit, Photo, Amenity, CalendarEntry,
│   │                    Reservation, ReservationNight, ReservationCharge, PriceRule,
│   │                    PricingRule, Payment, Review, Favorite, Notification,
│   │                    Complaint, AuditLog, PasswordResetToken, LoginAttempt + enum'lar,
│   │                    Analytics/ (CityPerformance, MonthlyTrendPoint, PropertyCancellationCount, CustomerSegment)
│   ├── Support/         DateRange, Money, Decimal, Clock, Logger, Paginator, Settings (config/app.php okuyucusu)
│   ├── Exception/
│   └── Seed/            DemoSeeder (el yapımı örnek veri), SyntheticDataSeeder (sabit tohumlu hacim; fotoğraf üretmez)
├── views/
├── storage/             data/ (JSON tablolar), uploads/, logs/, mail/, backups/ (son 7 yedek)
├── database/            migrations/ (001–006 .sql: 001–004 3NF şema, 005 görünüm/yordam/tetikleyici/olay,
│                        006 analiz indeksi), schema.sql, ornek-veri.sql,
│                        sorgular/ (doluluk-gelir-raporu.sql + 4 analiz-*.sql)
├── tests/               Unit, Integration, Concurrency
└── docs/
```

**Kontrol sorusu:** Veritabanını değiştirirsek yalnızca `src/Repository/` altındaki sınıflar (ve `Core/Container.php` içindeki depo fabrikaları) değişir; servisler, controller'lar ve görünümler değişmez. Bu, Aşama 3'te gerçekten böyle oldu: MySQL için yalnızca `src/Repository/MySql/` eklendi ve `Container::repository()` depo seçimini yapıyor (bölüm 13). Katman kuralları `tests/Unit/ArchitectureTest.php` ile kodla denetlenir.

## 2. Sınıf Diyagramı

Diyagram, çekirdek akışı gösterir: rezervasyon oluşturma, çakışma kontrolü, Strategy ile gecelik fiyat hesabı, State ile durum geçişleri, iptal ve iade. Controller yalnızca Service'i, Service yalnızca Repository arayüzünü çağırır. Yönetici analiz sınıfları (`AnalyticsService`, `AnalyticsRepositoryInterface` ve iki uygulaması) çekirdek akışa ait olmadığı için bu diyagramda yoktur; sınıf diyagramı [Bölüm 14.1](#141-analiz-katmanı-sınıf-diyagramı)'dedir.

```mermaid
classDiagram
    class ReservationController {
        +preview() Response
        +store() Response
        +pay() Response
        +cancel() Response
    }

    class ReservationService {
        +preview(customerId, unitId, DateRange, guests) ReservationPreview
        +create(CreateReservationRequest) CreateReservationResult
        +pay(number, customerId, succeed) Payment
        +cancelByCustomer(number, customerId, reason) Reservation
        +approve(number, hostId) Reservation
        +reject(number, hostId, reason) Reservation
    }
    class BookingConflictService {
        +validate(Property, BookableUnit, DateRange, guests, customerId) void
        +isBlocking(Reservation) bool
        +isAvailable(unitId, DateRange) bool
        +assertAvailable(unitId, DateRange) void
        +expireStaleHolds(unitId) int
        +suggestAlternatives(unitId, DateRange) DateRange[]
        +nightStatuses(unitId, from, to) array
    }
    class AvailabilityService {
        +availableUnits(Property, DateRange, guests) BookableUnit[]
        +monthCalendar(unitId, year, month) MonthCalendar
        +setCalendarRange(ownerId, unitId, from, to, status, price) int
    }
    class PricingService {
        +quote(BookableUnit, DateRange) PriceQuote
    }
    class RefundService {
        +quoteCustomerCancellation(Reservation, paid, today) RefundQuote
        +fullRefund(paid) RefundQuote
    }
    class ReservationStateMachine {
        +transition(Reservation, to, actorId, reason) Reservation
    }

    class PricingStrategyInterface {
        <<interface>>
        +apply(PricingContext) void
    }
    class BaseRateStrategy
    class SeasonalStrategy
    class WeekendStrategy
    class LongStayDiscountStrategy

    class CancellationPolicyInterface {
        <<interface>>
        +refundPercent(daysLeft) int
        +description() string
    }
    class FlexiblePolicy
    class ModeratePolicy
    class StrictPolicy

    class ReservationState {
        <<abstract>>
        +holdsNights() bool
        +allowedNext() ReservationStatus[]
        +canTransitionTo(status) bool
    }
    class PendingState
    class ConfirmedState
    class CancelledState
    class RejectedState
    class ExpiredState
    class CompletedState

    class ReservationRepositoryInterface {
        <<interface>>
        +findOverlapping(unitId, DateRange) Reservation[]
        +createWithNights(Reservation, charges, nights) Reservation
        +updateStatusIf(id, expected, new, changes) bool
        +releaseNights(reservationId) int
        +findExpiredHolds(now, unitId) Reservation[]
        +findByIdempotencyKey(key) Reservation
        +lockUnit(unitId) void
    }
    class JsonReservationRepository
    class MySqlReservationRepository
    class CalendarRepositoryInterface {
        <<interface>>
    }
    class PriceRuleRepositoryInterface {
        <<interface>>
    }
    class PaymentService

    class Reservation {
        +string number
        +DateTimeImmutable checkIn
        +DateTimeImmutable checkOut
        +ReservationStatus status
        +int totalPrice
        +CancellationPolicy cancellationPolicy
    }
    class BookableUnit {
        +RoomType roomType
        +int capacity
        +int basePrice
    }
    class Property {
        +BookingMode bookingMode
        +CancellationPolicy cancellationPolicy
    }
    class PriceQuote {
        +NightPrice[] nights
        +int total
    }

    ReservationController --> ReservationService
    ReservationService --> BookingConflictService
    ReservationService --> PricingService
    ReservationService --> RefundService
    ReservationService --> PaymentService
    ReservationService --> ReservationStateMachine
    ReservationService --> ReservationRepositoryInterface
    AvailabilityService --> BookingConflictService
    BookingConflictService --> ReservationRepositoryInterface
    BookingConflictService --> CalendarRepositoryInterface
    BookingConflictService --> ReservationStateMachine
    PricingService --> PricingStrategyInterface
    PricingService --> PriceRuleRepositoryInterface
    RefundService --> CancellationPolicyInterface
    ReservationStateMachine --> ReservationState

    BaseRateStrategy ..|> PricingStrategyInterface
    SeasonalStrategy ..|> PricingStrategyInterface
    WeekendStrategy ..|> PricingStrategyInterface
    LongStayDiscountStrategy ..|> PricingStrategyInterface
    FlexiblePolicy ..|> CancellationPolicyInterface
    ModeratePolicy ..|> CancellationPolicyInterface
    StrictPolicy ..|> CancellationPolicyInterface
    PendingState --|> ReservationState
    ConfirmedState --|> ReservationState
    CancelledState --|> ReservationState
    RejectedState --|> ReservationState
    ExpiredState --|> ReservationState
    CompletedState --|> ReservationState
    JsonReservationRepository ..|> ReservationRepositoryInterface
    MySqlReservationRepository ..|> ReservationRepositoryInterface

    PricingService ..> PriceQuote
    ReservationRepositoryInterface ..> Reservation
    Reservation --> BookableUnit
    BookableUnit --> Property
```

### Diyagramın okunuşu
- **Strategy (fiyat):** `PricingService`, fiyat kurallarını `PricingStrategyInterface` üzerinden sabit bir sırayla çalıştırır. Yeni kural eklemek yeni bir sınıf eklemektir.
- **Strategy (iade):** `RefundService`, rezervasyonda saklanan politikaya karşılık gelen `CancellationPolicyInterface` sınıfını kullanır.
- **State:** `ReservationStateMachine`, her durumun izin verdiği geçişleri durum sınıfına sorar; geçersiz geçiş reddedilir ve denetim kaydına yazılır.
- **Repository:** Servisler yalnızca `...RepositoryInterface` bilir. JSON (Aşama 2) ve MySQL/PDO (Aşama 3) uygulamaları aynı arayüzü uygular.
- **Çekirdek problem:** `BookingConflictService::assertAvailable`, `findOverlapping` ile çakışmaları arar. Aynı gün çıkış-giriş çakışma sayılmaz. Arama ve takvim de aynı sınıfı kullanır (tek kural, tek kod yolu).

> Sunumda anlatan: İrem Ablak

## 3. ER Diyagramı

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

### Türetilmiş nesneler (ER dışında)

`database/migrations/005_gelismis.sql` ve `006_analiz_indeksleri.sql` (NFR-20) ER diyagramındaki 20 tabloya **dokunmaz**: tablo, sütun, PK/FK/UK ve ENUM değişmedi. Eklenenler tablo değil, tabloların **üstündeki** nesnelerdir; bu yüzden diyagrama (ve `MySqlSchemaErTest` ile karşılaştırılan mermaid bloğuna) girmezler. Görünümler veri saklamaz (her sorguda hesaplanır, 3NF bozulmaz); tetikleyici, yordam ve olay ise tablo değildir. Ayrıntı, EXPLAIN ve testler: [veritabani.md](veritabani.md) Bölüm 8.

Görünümlerin hangi tabloları birleştirdiği:

```mermaid
flowchart LR
    reservations[(reservations)]
    bookable_units[(bookable_units)]
    properties[(properties)]
    users[(users)]
    payments[(payments)]
    reviews[(reviews)]

    reservations --> v1([v_rezervasyon_detay])
    bookable_units --> v1
    properties --> v1
    users --> v1

    reservations --> v2([v_odeme_ozet])
    payments --> v2

    properties --> v3([v_ilan_ozet])
    bookable_units --> v3
    reservations --> v3
    reviews --> v3
    payments --> v3
```

| Nesne | Tür | Ne yapar / hangi kuralı korur |
| --- | --- | --- |
| `v_rezervasyon_detay` | Görünüm | `reservations` + `bookable_units` + `properties` + `users` (4 tablo JOIN); rezervasyon başına bir satır, müşteri adı ve şehirle |
| `v_odeme_ozet` | Görünüm | Rezervasyon başına tahsilat (`LEFT JOIN payments`); yalnızca `basarili`, `kismen_iade`, `iade_edildi` ödemeler sayılır (BR-30) |
| `v_ilan_ozet` | Görünüm | İlan başına birim, rezervasyon, yayındaki yorum sayısı/ortalaması ve dönemsiz net gelir (5 tablo) |
| `sp_doluluk_gelir_raporu(p_baslangic, p_bitis, p_ilan_sahibi)` | Saklı yordam | `database/sorgular/doluluk-gelir-raporu.sql` ile aynı iki sonuç kümesi; birinci küme `reportRows()` ile eşit (BR-30, FR-30). Geçersiz dönem `SIGNAL SQLSTATE '45000'` |
| `trg_reservations_bu_durum` | Tetikleyici (`BEFORE UPDATE reservations`) | Durum makinesi: yalnızca izinli geçişler; son durumdan çıkış reddedilir. Durumu değiştirmeyen güncelleme serbesttir |
| `trg_reservations_bu_fiyat` | Tetikleyici (`BEFORE UPDATE reservations`) | BR-16: `total_price` değişmez (`<=>` ile NULL-güvenli) |
| `trg_properties_bd_silme` | Tetikleyici (`BEFORE DELETE properties`) | İlanlar fiziksel silinmez (`kaldirildi`); yalnızca `foreign_key_checks = 1` iken reddeder (kazara silme koruması, bkz. Bölüm 14.6) |
| `ev_temizlik` | Olay (günde bir) | Süresi geçmiş/kullanılmış `password_reset_tokens` ve kilidi 1 günden önce bitmiş `login_attempts` satırlarını siler; rezervasyon durumlarına **dokunmaz** |
| `ix_reservations_checkin (check_in, status, unit_id, customer_id)` | İndeks (006) | "Girişi `[başlangıç, bitiş)` aralığında" olan rezervasyonları okuyan analiz sorguları; aralık sütunu başta, diğerleri kapsayıcılık için |

Bu nesneler uygulama kurallarının yerine geçmez, onları tamamlayan ek katmandır; `FOREIGN_KEY_CHECKS = 0` ile çalışan bakım işlemleri (yedek geri yükleme, test boşaltma) tetikleyicilere takılmaz. Ders için tek parça `database/schema.sql` bu dosyaları DELIMITER'lı olarak içerir.

> Sunumda anlatan: İrem Ablak

## 4. Sıralama Diyagramı: Rezervasyon Oluşturma (Çekirdek: Çift Rezervasyon Önleme)

```mermaid
sequenceDiagram
    autonumber
    participant T as Tarayıcı
    participant C as ReservationController
    participant S as ReservationService
    participant P as PricingService
    participant B as BookingConflictService
    participant R as ReservationRepository

    T->>C: POST /rezervasyon (birimId, giriş, çıkış, kişi, idempotencyKey)
    C->>S: create(CreateReservationRequest)
    S->>R: lockUnit(birimId) işlemin ilk adımı
    Note over S,R: MySQL: BEGIN + SELECT ... FOR UPDATE (READ COMMITTED), JSON: flock(LOCK_EX) altında tek kritik bölüm. Kilit alınamazsa 2 yeniden denemeden sonra BusyException, "Yoğunluk var, lütfen tekrar deneyin" (kayıt yok)
    S->>R: findByIdempotencyKey(key)

    alt anahtar daha önce kullanılmış (çift gönderim, CS-06)
        R-->>S: mevcut Reservation
        S-->>C: mevcut Reservation
        C-->>T: 303 mevcut rezervasyon sayfası (yeni kayıt yok)
    else yeni istek
        S->>B: validate(ilan, birim, aralık, kişi) (BR-01, BR-02, BR-03, BR-14, BR-19)
        alt doğrulama geçersiz
            B-->>S: ValidationException
            S-->>C: ValidationException
            C-->>T: formu hata mesajıyla tekrar göster (kayıt yok)
        else doğrulama geçerli
            S->>B: assertAvailable(birimId, aralık)
            B->>R: findExpiredHolds(now, birimId)
                Note over B,R: Süresi dolmuş Beklemede kayıtlar işlem içinde<br/>Süresi Doldu yapılır ve geceleri serbest kalır (CS-05)
                B->>R: findOverlapping(birimId, aralık)
                B->>B: closedNights(birimId, aralık)
                alt çakışma var veya gece kapalı (CS-01, CS-04, CS-08)
                    B->>B: en çok 3 yakın müsait aralık hesapla (FR-36)
                    B-->>S: ConflictException(alternatifler)
                    S-->>C: ConflictException(alternatifler)
                    C-->>T: 409 "Tarihler müsait değil" + alternatif aralıklar (kayıt yok)
                else birim müsait
                    S->>P: quote(birim, aralık)
                    P-->>S: gece, indirim, vergi ve ek ücret kalemleri
                    alt fiyat değişti (A5)
                        S-->>C: PriceChangedException(yeni döküm)
                        C-->>T: yeni döküm, yeniden onay
                    else fiyat aynı
                        S->>R: createWithNights(rezervasyon, kalemler, geceler)
                        alt UNIQUE(birim, gece) ihlali veya yazma hatası (CS-01 yarışı, CS-12)
                            R-->>S: UniqueConstraintException / PersistenceException
                            S-->>C: ConflictException veya hata
                            C-->>T: hata mesajı (yarım rezervasyon veya yarım gece kaydı kalmaz)
                        else kayıt başarılı
                            R-->>S: Reservation (Beklemede, expires_at)
                            S-->>C: Reservation
                            C-->>T: 303 /rezervasyon/RZ-... "Beklemede" (anında 10 dk, onaylı 24 saat)
                        end
                    end
                end
        end
    end
```

> Sunumda anlatan: İrem Ablak

### Diyagramdaki durumlar

| Dal | Senaryo | Sonuç |
| --- | --- | --- |
| Başarılı | Birim müsait, kayıt ve geceler tek işlemde yazıldı | Rezervasyon Beklemede olur, geceler tutulur |
| Hata 1 | Çift gönderim (CS-06) | Yeni kayıt oluşmaz, mevcut rezervasyon gösterilir |
| Hata 2 | Geçersiz tarih, kapasite aşımı, pasif ilan | ValidationException, kayıt yok |
| Hata 3 | Kilit alınamadı | 2 deneme sonrası "yoğunluk" mesajı, kayıt yok |
| Hata 4 | Çakışma veya kapalı gece (CS-01, 04, 08) | ConflictException, en çok 3 alternatif önerilir |
| Hata 5 | UNIQUE(birim, gece) ihlali veya yazma hatası (CS-12) | Rollback, yarım kayıt kalmaz |

## 5. Tasarım Desenleri

### 5.1 Repository Deseni (Zorunlu)
1. **Problem:** Projede kullanıcı, ilan, müsaitlik, rezervasyon, ödeme, yorum, favori, bildirim ve şikâyet olmak üzere çok sayıda kalıcı veri varlığı vardır. Veriye erişim kodu (SQL, dosya okuma) doğrudan servis sınıflarının içine yazılırsa, Aşama 2'de JSON dosyalarıyla Aşama 3'te MySQL ile çalışmak istendiğinde tüm iş mantığı kodunun değişmesi gerekir.
2. **Desen:** Repository deseni; `UserRepositoryInterface`, `PropertyRepositoryInterface`, `ReservationRepositoryInterface`, `CalendarRepositoryInterface`, `ReviewRepositoryInterface` gibi arayüzler ve bunların `MySql*Repository` (Aşama 3) ile `Json*Repository` (Aşama 2) somut uygulamalarıyla kurulur. Servis sınıfları (`ReservationService`, `BookingConflictService`, `PricingService`) yalnızca arayüzü tanır; gerçek veritabanı sınıfını bilmez. Atomik işlem de bir arayüzdür (`TransactionManagerInterface`).
3. **Alternatif:** Servis sınıflarının içinde doğrudan PDO veya `file_get_contents()` çağrıları yapmak; yani katmansız, veri erişimi ile iş kuralını aynı sınıfta toplamak.
4. **Neden:** Depolama katmanı değiştiğinde (JSON → MySQL) yalnızca yeni bir `MySql*Repository` sınıfı yazılır; `ReservationService` ve `BookingConflictService` içindeki çekirdek iş kuralı (tarih çakışma kontrolü) hiç değişmez. Bu, SRS'teki NFR-08 (Bakım yapılabilirlik) ve FR-18 (çift rezervasyon engeli) gereksinimlerinin sürdürülebilir biçimde karşılanmasını sağlar.

### 5.2 Strategy Deseni (Fiyatlandırma)
1. **Problem:** SRS'teki FR-43, ilan sahibinin sezon, hafta sonu ve uzun konaklama kurallarını tanımlamasını; FR-14 ise gecelik fiyat ile vergi/ek ücretlerin ayrı ayrı hesaplanmasını zorunlu kılar. Aynı ilan için hafta sonu farklı fiyat, yüksek sezon farklı fiyat, uzun konaklamada indirim uygulanabilir. Bu kuralların tümünü `PricingService` içinde `if ($tarih hafta sonu mu) ... elseif ($sezon mu) ... elseif ($gece > 7) ...` zinciriyle yazmak hem okunması zor hem de yeni bir kural (örneğin "son dakika indirimi") eklendiğinde mevcut çalışan kodu bozar.
2. **Desen:** Strategy deseni; `PricingStrategyInterface` arayüzü ile `BaseRateStrategy`, `SeasonalStrategy`, `WeekendStrategy` ve `LongStayDiscountStrategy` somut strateji sınıfları üzerinden uygulanır. `PricingService::quote(BookableUnit, DateRange)` metodu, `PriceRuleRepositoryInterface`'ten gelen kuralları bir `PricingContext` içinde stratejilere sırayla (BR-23 – BR-26) uygular, her geceyi tek seferde kuruşa yuvarlar ve `PriceQuote` (gecelik döküm, indirim, vergi, ek ücret) döndürür. Sınıf diyagramında bu ilişki `PricingService --> PricingStrategyInterface` ve `WeekendStrategy ..|> PricingStrategyInterface` olarak gösterilmiştir.
3. **Alternatif:** Tek bir `PricingService` sınıfı içinde iç içe if/elseif bloklarıyla tüm fiyat kurallarını yönetmek; yani desensiz, tek sorumluluk ilkesini bozan çözüm.
4. **Neden:** Yeni bir fiyat kuralı (örneğin "bayram dönemi zammı" veya "erken rezervasyon indirimi") eklemek için mevcut `PricingService` veya diğer strateji sınıflarına dokunmadan yalnızca yeni bir sınıf (`HolidayPricingStrategy`) yazıp arayüzü uygulamak yeterlidir. Bu, Açık/Kapalı Prensibi'ne (OCP) uygundur; ayrıca her strateji bağımsız olarak birim testine tabi tutulabildiği için SRS'teki AC-08 (toplam fiyatın onay öncesi açık gösterimi) ve kılavuzdaki test şartı daha güvenilir biçimde karşılanır. Sunumda "Hangi sınıflar bu deseni oluşturuyor?" sorusuna `PricingStrategyInterface` ile dört somut strateji sınıfı sınıf diyagramı üzerinde gösterilerek cevap verilir.

### 5.3 State Deseni (Rezervasyon durum makinesi)
1. **Problem:** Rezervasyon altı durumdan geçer (Beklemede, Onaylandı, İptal Edildi, Reddedildi, Süresi Doldu, Tamamlandı) ve hangi durumun gecelerini tuttuğu çakışma kuralının temelidir (SRS 4.3). Geçiş kuralları servislerin içine dağınık `if ($status === ...)` blokları olarak yazılırsa, izinsiz bir geçiş (örneğin İptal Edildi → Onaylandı) gözden kaçar ve tutarsız doluluk oluşur.
2. **Desen:** State deseni; soyut `ReservationState` sınıfı ve `PendingState`, `ConfirmedState`, `CancelledState`, `RejectedState`, `ExpiredState`, `CompletedState` alt sınıflarıyla uygulanır. Her durum, gecelerini tutup tutmadığını (`holdsNights`) ve hangi durumlara geçebileceğini (`allowedNext`) bilir. Tüm geçişler tek yerden, `ReservationStateMachine::transition()` ile yapılır: izin denetlenir, koşullu güncelleme (`updateStatusIf`) yapılır, engellemeyen duruma geçildiyse geceler aynı işlemde serbest bırakılır ve denetim kaydı yazılır.
3. **Alternatif:** Durumu yalnızca bir metin alanı olarak tutup geçiş kurallarını her serviste ayrı ayrı `switch` ile denetlemek.
4. **Neden:** Geçiş tablosu tek bir yerde ve okunabilir sınıflarda durduğu için FR-15 ("tabloda olmayan her geçiş reddedilir") doğrudan test edilebilir (T-02: 36 durum çifti). Yeni bir durum eklemek yeni bir sınıf eklemektir; koşullu güncelleme sayesinde aynı anda iki işlem aynı rezervasyonun durumunu değiştirmeye çalışırsa yalnızca biri başarılı olur.

### 5.4 Strategy Deseni (İptal politikası ve iade)
1. **Problem:** Üç iptal politikası (Esnek, Orta, Katı) farklı eşik günleri ve iade oranları kullanır (BR-17); iade, rezervasyon anındaki politikaya göre hesaplanmalıdır (BR-29).
2. **Desen:** `CancellationPolicyInterface` arayüzü ve `FlexiblePolicy`, `ModeratePolicy`, `StrictPolicy` sınıfları. `RefundService`, rezervasyonda saklanan politika değerine karşılık gelen stratejiyi `CancellationPolicyFactory` ile alır ve kalan güne göre oranı ona sorar; tutarı kuruşa yarıdan yukarı yuvarlar.
3. **Alternatif:** `RefundService` içinde politika adına göre `if/else` zinciri.
4. **Neden:** Yeni bir politika (ör. "iade edilmez") yeni bir sınıftır; mevcut politikalar ve servis değişmez. Her politikanın eşik günleri (13/14, 4/5, 0/1) veri güdümlü testle (T-14) ayrı ayrı doğrulanır.

## 6. Risk Tablosu

| Kimlik | Risk | Kategori | Olasılık | Etki | Olasılık Puanı | Etki Puanı | Risk Skoru | Seviye | Önlem | İlgili Test / Gereksinim | Kaynak |
| :--- | :--- | :--- | :--- | :--- | :---: | :---: | :---: | :---: | :--- | :--- | :--- |
| **R1** | Eş zamanlı isteklerde "önce kontrol et, sonra kaydet" yarışı yüzünden çift rezervasyon oluşması | Çekirdek | Orta | Yüksek | 2 | 3 | 6 | Yüksek | Transaction + birim satırı kilidi (SELECT ... FOR UPDATE) + UNIQUE(birim, gece) kısıtı. Aşama 2'de dosya kilidi. T-05 (50 paralel istek) ve T-06 testleri. | T-05, T-06, FR-18, FR-33 | SRS 4.9 |
| **R2** | Sınır günü hatası: çıkış gününün gece sayılıp sayılmaması | Çekirdek | Yüksek | Yüksek | 3 | 3 | 9 | Yüksek | Yarı açık aralık [giriş, çıkış) tek tanımı. Tüm kodda tek karşılaştırma fonksiyonu (`DateRange::overlaps`). Veri güdümlü T-01 testi (8 durum). | T-01, BR-11, BR-13 | SRS 4.9 |
| **R3** | Arama ve rezervasyonun farklı kural uygulaması (aramada görünen ama rezervasyonda reddedilen birim) | Çekirdek | Orta | Orta | 2 | 2 | 4 | Orta | Kuralın tek kopyası (`BookingConflictService`). AvailabilityService kuralı kendisi yazmaz, bu servisi kullanır. T-08 tutarlılık testi. | T-08, FR-06, FR-10, FR-11 | SRS 4.9 |
| **R4** | Süresi dolmuş "hayalet" bekletmelerin geceleri gereksiz yere bloke etmesi | Çekirdek | Orta | Orta | 2 | 2 | 4 | Orta | Lazy expiry (çakışma kontrolü sırasında temizleme) + dakikada bir çalışan zamanlanmış görev. T-03 testi. | T-03, FR-34, CS-05 | SRS 4.9 |
| **R5** | Aşama 2'deki JSON depoda eşzamanlı yazmayla dosya bozulması veya çift kayıt | Çekirdek | Orta | Yüksek | 2 | 3 | 6 | Yüksek | flock(LOCK_EX) altında tek kritik bölüm. Önce geçici dosyaya yazıp yeniden adlandırma, yarım kalan yazma için günlük (journal). T-10 testi. | T-10, SRS 4.5 | SRS 4.9 |
| **R6** | Yarım kayıt: rezervasyon yazıldıktan sonra gece kaydı eklenirken hata veya sunucu kesintisi | Çekirdek | Düşük | Yüksek | 1 | 3 | 3 | Orta | Rezervasyon, gece ve kalemler tek atomik işlemde yazılır (`createWithNights`). Hata durumunda geri alma. T-07 hata enjeksiyon testi. | T-07, FR-33, CS-12 | SRS 4.6 (CS-12) |
| **R7** | Yapay zekâ üretimi kodun çakışma kontrolünü Controller'a veya yanlış katmana koyması | Çekirdek | Yüksek | Orta | 3 | 2 | 6 | Yüksek | Her istemde mimari tablo ve SRS Bölüm 4.7 bağlam olarak verilir. PR incelemesinde katman kuralı kontrol edilir (Controller → Repository oku yok). | SRS 4.7, katmanlı mimari | SRS 4.9 |
| **R8** | Kapsamın büyümesi (47 FR, çok sayıda varlık, kısıtlı süre) | Genel | Yüksek | Orta | 3 | 2 | 6 | Yüksek | Backlog'ta önce çekirdek etiketli işler. SRS'deki kapsam dışı listesine (overbooking, kanal yöneticisi, gerçek ödeme) sadık kalmak. | SRS 4.1, SRS 11.2 | Kılavuz (projeye uyarlandı) |
| **R9** | Bir üyenin katkı vermemesi (4 kişilik ekip, 4 rol) | Genel | Orta | Yüksek | 2 | 3 | 6 | Yüksek | Her issue'ya sorumlu atamak, haftalık toplantı, sorunu erken bildirmek, panoda Group by Assignees ile iş dağılımını izlemek. | GitHub Projects backlog | Kılavuz |
| **R10** | Aynı dosyada çakışan değişiklikler (Git) | Genel | Yüksek | Düşük | 3 | 1 | 3 | Orta | Dal + pull request, main için onay zorunluluğu, işleri dosya bazında bölmek. | Git dal ve PR akışı | Kılavuz |
| **R11** | Ortam sorunları (PHP sürümü, Composer, MySQL) | Genel | Düşük | Orta | 1 | 2 | 2 | Düşük | İlk hafta kurulum ve doğrulama (composer install). Sorun olursa Laragon. PHP >= 8.2 sürümünün herkeste aynı olduğunu kontrol etmek. | Adım 0: Composer kurulumu | Kılavuz |
| **R12** | Süre, limit ve iade oranı gibi sayısal kararların onaysız olması | Genel | Orta | Orta | 2 | 2 | 4 | Orta | Ekip içinde doğrulama toplantısı, ders yürütücüsüyle onay, değerlerin tek yerde (`config/app.php`) tutulması. | SRS 11.4 | SRS 11.4 (varsayımlar) |
| **R13** | Örnek verinin büyüklüğü (yaklaşık 3 yıl, ~27 bin rezervasyon) kurulum süresini ve belleği şişirir; PHP varsayılan bellek sınırı (128M) yetmez | Genel | Orta | Orta | 2 | 2 | 4 | Orta | `bin/migrate.php` ve `bin/seed.php` belleği `config/app.php` `seed_memory_limit` (1G) değerine yükseltir; senaryo adımı birimleri 20'şerli gruplar (`SyntheticDataSeeder::UNIT_CHUNK`); hacim `demo_ek_*` ve `demo_gecmis_gun` ayarlarıyla küçültülebilir; ders için hazır `database/ornek-veri.sql` | NFR-21, `SyntheticDataSeederTest` | Aşama 3 (final) |
| **R14** | Olay `ev_temizlik` MySQL sunucusunun saat dilimini (`NOW()`) kullanır; uygulama Europe/Istanbul ile çalışır, iki saat farklıysa eşikler kayar. Olay zamanlayıcısı (`event_scheduler`) kapalıysa hiç çalışmaz | Genel | Orta | Düşük | 2 | 1 | 2 | Düşük | Eşikler gevşek (süresi geçmiş jeton, 1 günlük kilit) ve olay rezervasyon durumlarına dokunmaz (onları `bin/gorev.php` yapar); zamanlayıcı kapalıysa yalnızca eski satırlar birikir. Test veritabanında olay `DISABLE` edilir | NFR-20, `MySqlAdvancedObjectsTest` | Aşama 3 (final) |
| **R15** | Tetikleyiciler yedek geri yükleme, örnek veri içe aktarma veya bakım işlemini engeller (ör. `trg_properties_bd_silme` toplu silmede, durum tetikleyicisi geri alınan veride); ya da tersine, `FOREIGN_KEY_CHECKS = 0` ile atlanır ve koruma sanıldığından zayıf kalır | Çekirdek | Orta | Orta | 2 | 2 | 4 | Orta | Bakım işlemleri (`Migrator::truncateAll()`, `MySqlDataSnapshot::importTables()`) `FOREIGN_KEY_CHECKS = 0` ile çalışır ve yalnızca `INSERT` yazar; durum ve fiyat tetikleyicileri `BEFORE UPDATE`, silme tetikleyicisi yalnızca denetim açıkken engeller. Tetikleyici "ek katman"dır, kesin engel değildir (Bölüm 14.6); asıl koruma uygulama + transaction + `UNIQUE` kalır | NFR-20, NFR-09, `MySqlAdvancedObjectsTest` | Aşama 3 (final) |

## 7. Kullanım Senaryosu (Use Case) Diyagramı

```mermaid
graph LR
    subgraph sub5["Otel / Kiralık Ev Rezervasyon Sistemi"]
        UC01["UC-01: Konaklama arama"]
        UC02["UC-02: Rezervasyon oluşturma"]
        UC03["UC-03: İlan, fiyat, takvim"]
        UC04["UC-04: İptal ve iade"]
        UC05["UC-05: Talep onay / ret"]
        UC06["UC-06: Üyelik ve giriş"]
        UC07["UC-07: Rezervasyon ve profil"]
        UC08["UC-08: Yorum ve şikâyet"]
        UC09["UC-09: Yönetici denetimi"]
        UC10["UC-10: Doluluk / gelir raporu"]
        UC11["UC-11: Otomatik durum geçişi"]
    end

    Ziyaretci([Ziyaretçi])
    Musteri([Müşteri])
    IlanSahibi([İlan sahibi])
    Yonetici([Yönetici])
    Sistem([Sistem / zamanlı görev])

    Musteri --> Ziyaretci

    Ziyaretci --- UC01
    Ziyaretci --- UC06

    Musteri --- UC01
    Musteri --- UC02
    Musteri --- UC04
    Musteri --- UC06
    Musteri --- UC07
    Musteri --- UC08

    IlanSahibi --- UC03
    IlanSahibi --- UC05
    IlanSahibi --- UC10

    Yonetici --- UC09
    Yonetici --- UC10
    Sistem --- UC11
```

## 8. Arayüz Sayfa Haritası

```mermaid
flowchart LR
subgraph HER["Herkes (ziyaretçi dahil)"]
  A["Ana sayfa ve arama"] --> B["Arama sonuçları"]
  B --> C["İlan detayı ve aylık takvim"]
  G["Giriş"]
  K["Kayıt ol"]
  PW["Parola sıfırlama"]
  PK["Posta kutusu (/posta-kutusu, yalnızca yerel)"]
end
subgraph MUS["Kayıtlı müşteri"]
  D["Rezervasyon onayı ve gecelik fiyat dökümü"] --> E["Rezervasyonlarım"]
  E --> F["İptal önizleme ve iade"]
  E --> Y["Yorum yaz"]
  H["Favoriler"]
  I["Profil"]
  BL["Bildirimler"]
  SK["Şikâyet oluştur"]
  SM["Şikâyetlerim (/sikayetlerim)"]
end
subgraph ILN["İlan sahibi (yalnızca ilan sahibi)"]
  J["İlan sahibi paneli"] --> L1["İlanlarım ve odalar"]
  L1 --> RS["Resim yükleme"]
  J --> TK["Takvim ve fiyat kuralları"]
  J --> GR["Gelen rezervasyonlar: onayla / reddet"]
  J --> RP["Doluluk ve gelir raporu"]
end
subgraph YON["Yönetici (yalnızca yönetici)"]
  O["Yönetici paneli"] --> KU["Kullanıcılar"]
  O --> IL["İlanlar: inceleme ve kaldırma"]
  O --> SC["Şikâyetler"]
  O --> YD["Yorum denetimi"]
  O --> YR["Raporlar"]
  O --> DN["Denetim kayıtları (/yonetim/denetim)"]
end
G --> A
K --> G
G -.-> PW
C -->|"giriş gerekir"| D
A --> H
A --> I
A --> BL
C -.-> SK
SK -.-> SM
G -->|"ilan sahibi rolü"| J
G -->|"yönetici rolü"| O
classDef her fill:#eef2f7,stroke:#5b6b82,color:#1b2430
classDef mus fill:#e3f1e8,stroke:#3d8b5a,color:#12301f
classDef iln fill:#fdf0d9,stroke:#b9852a,color:#3a2a08
classDef yon fill:#f9e1e1,stroke:#b04a4a,color:#3a1010
class A,B,C,G,K,PW,PK her
class D,E,F,Y,H,I,BL,SK,SM mus
class J,L1,RS,TK,GR,RP iln
class O,KU,IL,SC,YD,YR,DN yon
style HER fill:#f7f9fc,stroke:#c3ccd8,color:#1b2430
style MUS fill:#f4faf6,stroke:#b9dcc6,color:#12301f
style ILN fill:#fffaf0,stroke:#ecd5a6,color:#3a2a08
style YON fill:#fdf6f6,stroke:#e6c0c0,color:#3a1010
```

Renkler rolü gösterir: gri = herkes, yeşil = kayıtlı müşteri, turuncu = yalnızca ilan sahibi, kırmızı = yalnızca yönetici. Yetki sunucu tarafında da denetlenir (NFR-03): her rota `config/routes.php` içinde erişim kuralıyla tanımlıdır.

### 8.1 Ekran taslakları

| Taslak | Uygulamadaki sayfa |
| --- | --- |
| ![Ana sayfa](arayüz%20tasarımları/01-ana-sayfa.png) | `/` – `views/home/index.php` |
| ![Arama sonuçları](arayüz%20tasarımları/02-arama-sonuclari.png) | `/ara` – `views/property/search.php` |
| ![İlan detayı](arayüz%20tasarımları/03-ilan-detay-rezervasyon.png) | `/ilan/{id}` – `views/property/show.php` |
| ![Rezervasyon özeti](arayüz%20tasarımları/04-rezervasyon-ozeti.png) | `/rezervasyon/onizleme` – `views/reservation/preview.php` |
| ![Giriş / kayıt](arayüz%20tasarımları/05-giris-kayit.png) | `/giris` – `views/auth/login.php` |
| ![İlan sahibi paneli](arayüz%20tasarımları/06-ilan-sahibi-paneli.png) | `/panel/takvim` – `views/host/calendar.php` |

## 9. İzlenebilirlik Matrisi

Eşleme, SRS'teki FR kartlarının "Olay/Kullanım Senaryosu" ve "Destekleyici Materyal" alanlarından çıkarıldı (Ek B ile uyumlu). Kalın yazılan ÇEKİRDEK gereksinimdir.

> **Gereksinim → otomatik test eşlemesi** (her FR/NFR/BR/AC/CS/T kodunu doğrulayan PHPUnit testleri, JSON ve MySQL sonuçları, NFR-16 kapsamı) koddan üretilen [izlenebilirlik.md](izlenebilirlik.md) dosyasındadır; aşağıdaki tablo tasarım bileşeni eşlemesidir. Her gereksinim GitHub'da bir issue'dur (aşamalar milestone).

| UC | Senaryo | FR sayısı | Çekirdek FR | AC sayısı | Test sayısı |
| --- | --- | --- | --- | --- | --- |
| **UC-01** | Konaklama Arama | 5 | 3 | 4 | 3 |
| **UC-02** | Rezervasyon Oluşturma | 15 | 11 | 16 | 10 |
| **UC-03** | İlan/Fiyat/Takvim Yönetimi | 7 | 2 | 6 | 2 |
| **UC-04** | İptal ve İade | 5 | 4 | 5 | 2 |
| **UC-05** | Talep Onay/Ret | 4 | 2 | 2 | 1 |

| FR | Öncelik | UC-01 | UC-02 | UC-03 | UC-04 | UC-05 | BR | AC | Test | Tasarım bileşeni |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| **FR-01** | Zorunlu |  |  |  |  |  |  | 01 |  | AuthController → AuthService |
| **FR-02** | Zorunlu |  |  |  |  |  |  |  |  | AuthController → AuthService |
| **FR-03** | Zorunlu |  |  |  |  |  |  |  |  | AuthController → AuthService |
| **FR-04** | Gerekli |  |  |  |  |  |  |  |  | AuthController → AuthService |
| **FR-05** | Zorunlu |  |  |  |  |  |  | 06, 07 |  | Router + Kernel (rota yetkisi), servislerde sahiplik denetimi |
| **FR-06** | Çekirdek | ● |  |  |  |  | BR-01, BR-02, BR-14 | 02, 20 | T-08 | PropertyController → PropertyService → BookingConflictService |
| **FR-07** | Gerekli | ● |  |  |  |  |  | 29 |  | PropertyController → PropertyService |
| **FR-08** | Gerekli | ● |  |  |  |  |  |  |  | PropertyController → PropertyService |
| **FR-09** | Zorunlu |  |  |  |  |  | BR-06 |  |  | PropertyController → PropertyService |
| **FR-10** | Çekirdek | ● | ● |  |  |  |  | 32 | T-08 | PropertyController → AvailabilityService → BookingConflictService |
| **FR-44** | Çekirdek | ● | ● |  |  |  | BR-23, BR-26 |  | T-12, T-13 | PropertyController → PricingService |
| **FR-11** | Çekirdek |  | ● |  |  |  |  | 12 | T-05 | ReservationController → BookingConflictService |
| **FR-12** | Çekirdek |  | ● |  |  |  | BR-05, BR-15 |  |  | ReservationController → ReservationService |
| **FR-13** | Zorunlu |  | ● |  |  |  |  | 04 |  | ReservationController → ReservationService |
| **FR-18** | Çekirdek |  | ● |  |  |  | BR-11, BR-12, BR-13 | 05, 13, 22 | T-05, T-06, T-11 | ReservationController → BookingConflictService |
| **FR-33** | Çekirdek |  | ● |  |  |  |  | 12 | T-07 | ReservationService → BookingConflictService |
| **FR-34** | Çekirdek |  | ● |  |  |  | BR-15 | 15 | T-03 | ReservationService → BookingConflictService |
| **FR-35** | Çekirdek |  | ● |  |  |  |  | 17 | T-04 | ReservationController → ReservationService |
| **FR-36** | Çekirdek |  | ● |  |  |  |  | 12 |  | ReservationController → BookingConflictService |
| **FR-37** | Zorunlu |  | ● |  |  |  | BR-05 | 19 |  | ReservationController → PaymentService |
| **FR-14** | Çekirdek |  | ● |  |  |  | BR-07, BR-16, BR-23, BR-26 | 08, 21, 23, 24, 25 | T-12, T-13 | ReservationController → PricingService |
| **FR-43** | Çekirdek |  |  | ● |  |  | BR-23, BR-26 | 25 | T-12 | HostController → PriceRuleService (hesap: PricingService) |
| **FR-15** | Çekirdek |  | ● |  | ● | ● | BR-12 |  | T-02 | ReservationService → ReservationStateMachine |
| **FR-16** | Gerekli |  |  |  |  |  |  | 06 |  | ReservationController → ReservationService |
| **FR-17** | Çekirdek |  |  |  | ● |  | BR-17, BR-18 | 16, 26, 27 | T-02, T-14 | ReservationController → ReservationService |
| **FR-40** | Zorunlu |  |  |  |  |  | BR-09, BR-30 |  |  | bin/gorev.php → ScheduledTaskService → ReservationService |
| **FR-45** | Çekirdek |  |  |  | ● |  | BR-17, BR-27, BR-28, BR-29 | 26, 27, 28 | T-14 | ReservationController → RefundService |
| **FR-20** | Zorunlu |  |  | ● |  |  |  | 07 |  | HostController → PropertyService |
| **FR-21** | Zorunlu |  |  | ● |  |  | BR-08 | 07 |  | HostController → PropertyService |
| **FR-22** | Çekirdek |  |  | ● |  |  | BR-22 | 18, 25 | T-09 | HostController → AvailabilityService |
| **FR-23** | Çekirdek |  |  |  |  | ● | BR-05, BR-08, BR-15 | 07 |  | HostController → ReservationService |
| **FR-38** | Zorunlu |  |  | ● |  |  | BR-05, BR-17 | 28 |  | HostController → PropertyService |
| **FR-42** | Zorunlu |  |  | ● |  |  | BR-04 | 29 |  | HostController → PropertyService |
| **FR-46** | Gerekli |  |  | ● |  |  |  | 31 |  | HostController → PhotoService |
| **FR-19** | İsteğe bağlı |  |  |  |  |  |  |  |  | ProfileController → FavoriteService |
| **FR-24** | Gerekli |  |  |  |  |  | BR-09, BR-21 |  |  | ReviewController → ReviewService |
| **FR-25** | Gerekli |  |  |  |  |  | BR-10 |  |  | AdminController → ReviewService |
| **FR-26** | Gerekli |  | ● |  | ● | ● |  |  |  | ReservationService → NotificationService |
| **FR-27** | Gerekli |  |  |  |  |  |  |  |  | ComplaintController → ComplaintService |
| **FR-31** | Gerekli |  |  |  |  |  |  |  |  | ProfileController → UserService |
| **FR-32** | Gerekli |  | ● |  |  | ● |  | 06, 07 |  | ReservationController → ReservationService |
| **FR-28** | Gerekli |  |  |  |  |  | BR-10 | 09 |  | AdminController → PropertyService |
| **FR-29** | Gerekli |  |  |  |  |  | BR-10 |  |  | AdminController → UserService |
| **FR-30** | Gerekli |  |  |  |  |  | BR-30 | 30 | T-15 | AdminController, HostController → ReportService |
| **FR-47** | İsteğe bağlı |  |  |  |  |  | BR-30 |  |  | AdminController → AnalyticsService → AnalyticsRepositoryInterface (Json/MySql); Bölüm 14 |
| **FR-39** | Çekirdek |  |  |  | ● |  | BR-10, BR-28 | 09, 27 |  | AdminController → PropertyService → ReservationService |
| **FR-41** | Gerekli |  |  |  |  |  | BR-10 |  |  | ReservationStateMachine, AdminController → AuditService |

18 FR hiçbir UC'ye bağlı değil (FR-01–05, 09, 16, 19, 24, 25, 27–31, 40, 41, 47): hesap, profil, yorum, yönetim ve rapor işlevleri. Bu 18 FR, SRS 9.6–9.11 (UC-06–UC-11) senaryolarında ve docs/izlenebilirlik.md üzerinden izlenmektedir.

İşlevsel olmayan gereksinimlerden bu aşamada eklenenler:

| NFR | Konu | Tasarım bileşeni | Doğrulama |
| --- | --- | --- | --- |
| **NFR-20** | Veritabanı düzeyinde bütünlük savunması ve nesneler | `005_gelismis.sql` (3 görünüm, `sp_doluluk_gelir_raporu`, 3 tetikleyici, `ev_temizlik`) ve `006_analiz_indeksleri.sql`; Bölüm 3 "Türetilmiş nesneler", Bölüm 14.4 | `tests/Integration/MySql/MySqlAdvancedObjectsTest.php`, `MySqlQueryIndexTest.php` |
| **NFR-21** | Örnek verinin tekrarlanabilirliği | `DemoSeeder` + `SyntheticDataSeeder` (sabit tohum), `ConsistencyAuditService`; Bölüm 14.5 | `tests/Integration/SyntheticDataSeederTest.php`, H-11 |

## 10. Akış Diyagramları

Genel senaryo akışı

```mermaid
flowchart LR
V([Ziyaretçi]) --> UC1[UC-01 Arama]
UC1 -->|müsait ilan seç| UC2[UC-02 Rezervasyon<br/>ÇEKİRDEK]
UC2 -->|onaylı mod: Beklemede| UC5[UC-05 Onay/Ret]
UC2 -->|anında mod: ödeme| ON([Onaylandı])
UC5 -->|Onay| ON
UC5 -->|Ret| RD([Reddedildi])
ON -->|giriş gününden önce| UC4[UC-04 İptal ve iade<br/>ÇEKİRDEK]
UC4 --> IC([İptal Edildi, geceler serbest])
ON -->|çıkış geçti, FR-40| TM([Tamamlandı])
HS([İlan sahibi]) --> UC3[UC-03 İlan, fiyat, takvim]
UC3 -.->|fiyat kuralı, takvim, birim| UC1
UC3 -.->|kapatma çakışma denetimi FR-22| UC2
class UC2,UC4 core
classDef core fill:#fed7aa,stroke:#c2410c,color:#1c1b19
```

UC-02 Rezervasyon oluşturma (temel akış ve A1–A7 alternatifleri)

```mermaid
flowchart TD
A([Müşteri: ilan ve birim seç, tarih/kişi gir]) --> B[Ön kontrol: müsaitlik + kapasite<br/>FR-06, FR-10]
B --> C[Fiyat dökümü göster<br/>FR-14, FR-44]
C --> D{Kullanıcı onaylar?}
D -- Hayır --> Z([Bitiş: geceler tutulmaz])
D -- Evet --> E{Oturum var?}
E -- Hayır --> E1[Girişe yönlendir, seçimleri koru A6] --> E
E -- Evet --> F{Aynı idempotency anahtarı?<br/>FR-35}
F -- Evet --> F1[Mevcut rezervasyonu göster A4] --> Y
F -- Hayır --> G[ATOMİK İŞLEM FR-33<br/>birimi kilitle, süresi dolan bekletmeleri temizle]
G --> H{Çakışma var mı?<br/>FR-11, FR-18}
H -- Evet --> H1[Geri al, 3 alternatif aralık öner<br/>A1, FR-36] --> Z
H -- Hayır --> I{Fiyat değişti mi?}
I -- Evet --> I1[Yeni döküm, yeniden onay A5] --> C
I -- Hayır --> J[Beklemede kaydet + geceleri ayır<br/>numara üret, FR-12, FR-13]
J --> K{Rezervasyon modu?<br/>FR-38}
K -- Anında --> L[Simüle ödeme FR-37]
L -- Başarılı --> M[Onaylandı]
L -- Başarısız --> N[Beklemede kalır, yeniden dene A3]
N -- Süre dolar FR-34 --> X[Süresi Doldu, geceler serbest]
K -- Onaylı --> O[İlan sahibine bildirim, UC-05]
O -- Onay --> M
O -- Ret --> R[Reddedildi, geceler serbest]
O -- 24 saat dolar --> X
M --> Y([Durum, numara ve bildirim FR-26])
class G,H core
classDef core fill:#fed7aa,stroke:#c2410c,color:#1c1b19
```

## 11. Maliyet-Değer Grafiği

```mermaid
%%{init: {"quadrantChart": {"chartWidth": 900, "chartHeight": 700, "pointLabelFontSize": 10, "pointTextPadding": 4}}}%%
quadrantChart
    title Gereksinim maliyet-değer grafiği (SRS v2.4)
    x-axis Düşük maliyet --> Yüksek maliyet
    y-axis Düşük değer --> Yüksek değer
    quadrant-1 Stratejik (pahalı, değerli)
    quadrant-2 Önce yap (ucuz, değerli)
    quadrant-3 Fırsat (ucuz, düşük değer)
    quadrant-4 Ertelenebilir (pahalı, düşük değer)
    FR-19: [0.065, 0.100] radius: 6, color: #2563eb
    FR-03: [0.065, 0.420] radius: 6, color: #2563eb
    FR-13: [0.100, 0.420] radius: 6, color: #2563eb
    FR-32: [0.135, 0.420] radius: 6, color: #2563eb
    FR-04: [0.225, 0.260] radius: 6, color: #2563eb
    FR-08: [0.260, 0.260] radius: 6, color: #2563eb
    FR-25: [0.295, 0.260] radius: 6, color: #2563eb
    FR-26: [0.225, 0.225] radius: 6, color: #2563eb
    FR-27: [0.260, 0.225] radius: 6, color: #2563eb
    FR-31: [0.295, 0.225] radius: 6, color: #2563eb
    FR-29: [0.225, 0.190] radius: 6, color: #2563eb
    FR-37: [0.225, 0.420] radius: 6, color: #2563eb
    FR-40: [0.260, 0.420] radius: 6, color: #2563eb
    FR-28: [0.295, 0.420] radius: 6, color: #2563eb
    FR-01: [0.225, 0.580] radius: 6, color: #2563eb
    FR-02: [0.260, 0.580] radius: 6, color: #2563eb
    FR-09: [0.295, 0.580] radius: 6, color: #2563eb
    FR-35: [0.225, 0.545] radius: 6, color: #c2410c
    FR-16: [0.260, 0.545] radius: 6, color: #2563eb
    FR-21: [0.295, 0.545] radius: 6, color: #2563eb
    FR-38: [0.225, 0.510] radius: 6, color: #2563eb
    FR-20: [0.225, 0.740] radius: 6, color: #2563eb
    FR-42: [0.260, 0.740] radius: 6, color: #2563eb
    FR-24: [0.385, 0.260] radius: 6, color: #2563eb
    FR-41: [0.420, 0.260] radius: 6, color: #2563eb
    FR-07: [0.385, 0.420] radius: 6, color: #2563eb
    FR-36: [0.420, 0.420] radius: 6, color: #c2410c
    FR-46: [0.455, 0.420] radius: 6, color: #2563eb
    FR-05: [0.385, 0.580] radius: 6, color: #2563eb
    FR-10: [0.420, 0.580] radius: 6, color: #c2410c
    FR-34: [0.455, 0.580] radius: 6, color: #c2410c
    FR-43: [0.385, 0.545] radius: 6, color: #c2410c
    FR-44: [0.385, 0.740] radius: 6, color: #c2410c
    FR-15: [0.420, 0.740] radius: 6, color: #c2410c
    FR-23: [0.455, 0.740] radius: 6, color: #c2410c
    FR-39: [0.385, 0.705] radius: 6, color: #c2410c
    FR-17: [0.385, 0.900] radius: 6, color: #c2410c
    FR-30: [0.545, 0.420] radius: 6, color: #2563eb
    FR-33: [0.545, 0.740] radius: 6, color: #c2410c
    FR-22: [0.580, 0.740] radius: 6, color: #c2410c
    FR-06: [0.545, 0.900] radius: 6, color: #c2410c
    FR-12: [0.580, 0.900] radius: 6, color: #c2410c
    FR-14: [0.615, 0.900] radius: 6, color: #c2410c
    FR-45: [0.545, 0.865] radius: 6, color: #c2410c
    FR-11: [0.705, 0.900] radius: 6, color: #c2410c
    FR-18: [0.740, 0.900] radius: 6, color: #c2410c
    FR-47: [0.700, 0.150] radius: 6, color: #2563eb
```

## 12. Aşama 2 Uygulama Notları (JSON prototip)

### 12.1 JSON deposu ve çift rezervasyon güvencesi

| SRS 4.5 güvence katmanı | Aşama 2 karşılığı (kod) |
| --- | --- |
| 1. Uygulama | `BookingConflictService::assertAvailable` – Bölüm 4.4 kuralının tek kopyası |
| 2. İşlem + birim kilidi | `JsonDatabase::transaction` – tüm okuma-kontrol-yazma tek `flock(LOCK_EX)` altında; hata olursa bellekteki değişiklik atılır (geri alma) |
| 3. Veri kısıtı (son savunma) | `JsonSchema`: `reservation_nights` için `UNIQUE (unit_id, night_date)`; ihlalde `UniqueConstraintException` → çakışma |
| Kilit zaman aşımı | 5 sn, en çok 2 yeniden deneme → `BusyException` ("yoğunluk, tekrar deneyin") |
| Dosya bozulması | Geçici dosyaya yaz + yeniden adlandır; yarıda kalırsa günlük (`.journal.json`) ile tamamlanır |
| Koşullu güncelleme | `updateStatusIf(id, beklenen, yeni)` – `UPDATE ... WHERE id = ? AND status = ?` karşılığı; etkilenen satır 0 ise işlem reddedilir |

Aşama 3'te aynı arayüzler PDO ile yazıldı: `beginTransaction()`, `SELECT ... FOR UPDATE` ile birim kilidi ve tablo düzeyinde `UNIQUE` kısıtı (bölüm 13.2).

### 12.2 SRS'nin açık bıraktığı noktalarda verilen kararlar

| Konu | Karar | Gerekçe |
| --- | --- | --- |
| Onaylı modda ödeme | Simüle ödeme talep anında alınır; rezervasyon ilan sahibi onayına kadar Beklemede kalır. İlan sahibi ödemesi alınmamış talebi onaylayamaz. | BR-28 / AC-27 "ret ve süre dolumunda ödenen tutarın tamamı iade edilir" kuralı ancak ödeme alınmışsa anlamlıdır; raporlardaki gelir de böylece tutarlı olur. |
| "Müsait değil" yanıtı | Hangi gecelerin dolu olduğu da söylenir (başka rezervasyonun geceleri ve kapatılan geceler; `BookingConflictService::unavailableNights`). Bir konaklamanın çıkış günü bu listede yer almaz. | Neden gösterilmeyince kullanıcı reddi çıkış günü kuralına bağladı (hata kaydı H-01). Tarihler takvimde zaten herkese açık olduğu için başka kullanıcının bilgisi sızmaz (NFR-04). |
| PHP uyarıları | İstek işlenirken oluşan uyarı (warning, notice) `Kernel` tarafından istisnaya çevrilir: günlüğe yazılır, kullanıcı sade hata sayfası görür. `public/index.php` `display_errors` ayarını kapatır. | Ödev 4. bölüm: kullanıcıya dosya yolu ve teknik ayrıntı gösterilmez. WAMP'ta `display_errors` açık olduğu için uyarılar dosya yoluyla sayfaya basılıyordu (hata kaydı H-05). |
| Fiyat kuralı tekilliği (FR-43) | Aynı adda ikinci vergi/ek ücret ve aynı kapsamda aynı gece eşiğinde ikinci uzun konaklama kuralı eklenemez. | Her vergi fiyata ayrı eklenir; tekrar eden vergi iki kez alınıyordu (hata kaydı H-07). |
| Rezervasyon iletişim bilgileri | Rezervasyonda ad soyad, telefon ve not alanları tutulur. | Ekran taslağı 04 bu alanları istiyor; FR-32 iletişim bilgisinin yalnızca müşteri ve ilan sahibine gösterilmesini istiyor. |
| Giriş kısıtı (NFR-15) | `login_attempts` tablosunda e-posta başına sayaç ve kilit zamanı tutulur. | ER'de yer alır (Bölüm 3); NFR-15 için gerekli. |
| İlan silme (FR-21) | Gelecekte Beklemede veya Onaylandı rezervasyonu olan ilan silinemez; pasife alınabilir. | Bekleyen talepleri olan ilanın silinmesi müşteriyi ortada bırakır. |
| Tamamlandı geçişi (FR-40) | Çıkış günü gelen (çıkış ≤ bugün) Onaylandı rezervasyonlar tamamlanır. | FR-40 ölçütü: "çıkış tarihi gelmemiş rezervasyonlar değişmez". |
| Rapor dönemi (BR-30) | Başlangıç ve bitiş günü dahildir; aktif birim = durumu aktif ve ilanı aktif/pasif olan birim. | BR-30'da dönem sınırı ve "aktif birim" tanımlı değildi. |
| Parola sıfırlama e-postası | Varsayılan: e-posta servisi olmadığı için ileti `storage/mail/` klasörüne yazılır ve geliştirme ortamında `/posta-kutusu` sayfasında görünür (yalnızca yerel istek; `EVOTEL_POSTA_KUTUSU=0` ile kapanır; `Cache-Control: no-store`). İsteğe bağlı: `config/yerel.php` ile gerçek gönderim (`SmtpMailer`: STARTTLS veya TLS, AUTH PLAIN/LOGIN, UTF-8 konu; harici kütüphane yok). İkisi aynı `MailerInterface`'i uygular (Strategy); `AuthService` değişmez. | SRS 2.5: e-posta harici servise bağlıdır; FR-04 "yapılandırılmış doğrulama yöntemi"ne izin verir. Posta kutusunda sıfırlama jetonları bulunduğu için sayfa uzaktan açılmaz. |
| Hesap varlığı (FR-04) | Kayıtlı olmayan adres için de aynı mesaj ve aynı yönlendirme verilir, ileti gönderilmez. Sıfırlama bağlantısı açılırken de süresi (60 dakika) ve kullanılıp kullanılmadığı denetlenir; geçersizse form gösterilmez (410), nedeni ve yeni bağlantı isteme düğmesi gösterilir (hata kaydı H-02). Gönderim başarısız olursa "gönderildi" denmez: 503 gösterilir, olay günlüğe yazılır (`eposta_gonderilemedi`). | OWASP parola sıfırlama önerisi: hesabın var olup olmadığı yanıttan anlaşılmamalı. Sınırlama: SMTP kipinde gönderim eşzamanlıdır; yanıt süresindeki fark hesap varlığını sezdirebilir. Gerçek kullanımda gönderim kuyruğa alınmalıdır. |
| Şikâyet akışı (FR-27) | Şikâyet "Yeni" durumuyla Yönetim → Şikâyetler kutusuna düşer ve aktif yöneticilere bildirim gider. Yönetici durumu veya notu güncelleyince şikâyet sahibine bildirim gider; kullanıcı şikâyetini Şikâyetlerim (`/sikayetlerim`) sayfasından izler. Formda ilan listeden seçilir. Yönetici notu en çok 2000 karakterdir; listede olmayan bir durum değeri reddedilir ("Geçersiz durum."), kayıt değişmez. | FR-27 ölçütü yönetici panelinde listelemeyi ister; kullanıcının şikâyetin nereye gittiğini ve sonucunu görebilmesi için bildirim ve izleme sayfası eklendi. Şikâyet ilan sahibine değil yönetime gider. |
| Arayüz teması | Modern konaklama teması (14.11, Airbnb/Booking tarzı). Zemin beyaz. Tek canlı vurgu rengi mercan (`#C93650`), üzerinde beyaz metin 5,1:1. Yazı tipi baştan sona Plus Jakarta Sans. Kartlarda 16 px, düğme ve girdilerde 12 px köşe; yumuşak gölgeler. Ana sayfada hap biçimli arama çubuğu ve tür kısayolları var. İlan kartında görsel öndedir, tür rozeti görselin üstünde durur. İlan sahibi panelinde yan menü kullanılır, telefonda yatay şeride dönüşür. Yönetim sekmeleri hap biçimlidir, durum rozetleri yumuşak renklidir. Belirteçler `public/assets/app.css` başındaki `:root` bloğunda Bootstrap 5 değişkenleriyle tanımlıdır. 08.11'deki resmi/minimalist temanın (kırık beyaz, koyu yeşil, serif başlık) yerini aldı. | Ders kuralı framework'ü yasaklar, arayüz HTML/CSS/Bootstrap ile yazılır. Bu yüzden Lovable'ın ürettiği React/Tailwind kodu kullanılmaz; prototipten yalnızca tasarım belirteçleri alınır. Simgeler emoji ile verilir (resim/ikon dosyası hazırlanmaz). NFR-12 gereği metin kontrastları en az 4,5:1, form alanı kenarı en az 3:1'dir. Hareket azaltma tercihinde kayma efektleri kapanır. |
| Örnek veri fotoğrafları (FR-46) | Örnek veride fotoğraf yoktur; ilanlar emoji yer tutucuyla görünür, gerçek fotoğraflar ilan sahibi panelinden yüklenir. Çizim üreten kod depoda yoktur. | Ders kuralı: "Resim, ikon veya çizim dosyası hazırlanmaz." Çalışma zamanında GD ile üretilen çizimler de bu kurala aykırı sayıldığı için 09.11.2026'da kapatıldı; çizim kodu (`DemoPhotoPainter`) ve `demo_photos` ayarı 10.11.2026'da depodan silindi. |
| Erişilebilirlik (NFR-12) | Form alanlarının hepsi etiketlidir. İkincil metin rengi `#5f6672`'dir (kullanılan bütün zeminlerde en az 4,5:1). Klavye odağı her öğede 2 px koyu yeşil çerçeveyle görünür. Seçim listeleri değer değişince formu kendiliğinden göndermez; yanındaki "Göster" / "Uygula" düğmesiyle gönderilir. Yalnızca yıldızla gösterilen puanın metin karşılığı (`aria-label`) vardır. | WCAG 2.1 AA: 1.4.3 kontrast, 2.4.7 görünür odak, 3.2.2 girdide bağlam değişmez (klavyede ok tuşu her basışta değeri değiştirir; otomatik gönderim sayfayı her seferinde yeniler). 10.11.2026'da 26 sayfada (ziyaretçi, müşteri, ilan sahibi, yönetici) kontrast tarayıcıda ölçüldü. |
| Profil alanları (SRS 11.5 açık karar) | Yalnızca ad, soyad ve parola değiştirilebilir; e-posta ve rol değiştirilemez. | SRS 11.5'teki öneri uygulandı. |
| Yorum denetimi durumları | `yayinda`, `incelemede`, `gizlendi`. | ER'de değerler belirtilmemişti. |

### 12.3 Sayfanın bir bölümünü kendiliğinden yenileme (ders kalıbı ve JSON)

| Sayfa bölümü | Adres | Yanıt | Süre |
| --- | --- | --- | --- |
| Rezervasyon durumu ve kalan bekletme süresi | `GET /api/rezervasyon/{no}/durum` | JSON | 5 sn |
| İlan detayındaki aylık müsaitlik takvimi | `/parca/takvim` | HTML parça | 5 sn |
| İlan sahibinin gelen rezervasyonlar tablosu | `/parca/panel-rezervasyonlar` | HTML parça | 5 sn |
| Üst menüdeki okunmamış bildirim sayısı | `/parca/bildirim-sayaci` | HTML parça | 5 sn |

İki biçim birlikte kullanılır. Ders kalıbında (3. bölüm) parça yalnızca bölümün HTML'ini üretir; sayfadaki betik `fetch` ile alır, `innerHTML` ile yerine koyar, `setInterval` ile yineler. Aşama 2 ödevi ise kısmi yenilemenin JSON yanıtla yapılmasını ister; bunun için **rezervasyon durumu** seçildi (bekletme süresi çekirdek problemin parçasıdır). Sayfa ilk açılışta durumu sunucuda HTML olarak basar (`views/reservation/_status.php`); betik 5 saniyede bir JSON alır (`{"basarili":true,"durum","etiket","rozet","kalan_saniye","kalan_metin","bitis","mesaj","saat"}`) ve yalnızca `data-alan` işaretli öğeleri `textContent` ile günceller. Kalan süre sunucuda hesaplanır (`ReservationView::statusSummary`); tarayıcı yalnızca gelen değeri yazar. Durum sayfa açıldığından beri değiştiyse (ör. ilan sahibi onayladı) kullanıcıya sayfayı yenilemesi söylenir, çünkü işlem düğmeleri eskimiştir.

Her parça ve JSON ucu oturumu okuduktan hemen sonra `session_write_close()` çağırır ve rota yetkisinden geçer (JSON ucunda müşteri, ilgili ilan sahibi veya yönetici: `ReservationService::viewFor`).

**Beklenmeyen yanıtta kullanıcıya gösterilen davranış** (`views/layout.php` başındaki `bolumIstegi`, `jsonIstegi`, `bolumUyarisi`): sunucuya ulaşılamazsa, `4xx/5xx` dönerse veya JSON beklenirken başka bir yanıt gelirse bölümün başında anlaşılır bir uyarı çıkar ("Sunucuya ulaşılamadı; bağlantınızı kontrol edin…", "Bu bölümü görme yetkiniz yok…" gibi); son geçerli içerik ekranda kalır, bir sonraki başarılı yanıtta uyarı kendiliğinden kalkar. Menüdeki bildirim sayacında yer dar olduğu için açıklamalı bir uyarı işareti gösterilir. Fiyat önizlemesi (`/api/musaitlik`) ve canlı arama da aynı şekilde davranır; favori düğmesi bağlantı kopunca düğmenin altında uyarı gösterir.

Oturum zaman aşımı ile ilişkisi (`src/Core/Kernel.php`):

- Kendiliğinden yenileme istekleri kullanıcı işlemi sayılmaz: `/parca/` ve `GET /api/` istekleri son işlem zamanını ilerletmez. Böylece açık bırakılan bir sayfa 60 dakikalık oturum zaman aşımını erteleyemez.
- Oturum sayacı: giriş yapmış kullanıcıya sayfanın altında kalan süre gösterilir. Sayfa yenilenince sunucunun verdiği tam süreden başlar; sayfada tıklama `POST /api/oturum` ile bildirilir (en çok 10 saniyede bir, CSRF jetonuyla) ve sunucu süreyi yeniler. Sayaç sıfıra inince `GET /api/oturum` ile sorulur (süreyi uzatmaz); oturum bitmişse giriş sayfasına gidilir. Yalnızca tarayıcıda sıfırlanan bir sayaç gerçek zaman aşımıyla tutarsız kalacağı için kullanılmadı.
- Giriş gerektiren bir parça ya da `fetch` isteği, oturum yoksa veya süresi dolduysa giriş sayfasına yönlendirilmez (giriş formu bölümün içine basılmasın); `401 Oturum gerekli.` alır. Her oturumlu sayfada çalışan bildirim sayacı betiği `401` görünce giriş sayfasına gider; uyarı mesajı orada gösterilir.
- Parça isteğindeki diğer hatalar (`400`, `403`, `404` vb.) tam hata sayfası yerine tek satırlık uyarı parçası olarak döner (`views/errors/fragment.php`).

### 12.4 Testler (SRS 4.8 / 4.10 / 4.11 eşlemesi)

| SRS testi | Dosya |
| --- | --- |
| T-01 (8 durum) | `tests/Unit/Support/DateRangeTest.php` |
| T-02 (durum geçişleri) | `tests/Unit/Service/ReservationStateTest.php`, `tests/Integration/ReservationFlowTest.php` |
| T-03, T-04, T-07, T-08, T-09, T-11 | `tests/Integration/ReservationFlowTest.php` |
| T-05, T-06, T-10 (gerçek paralel süreçler) | `tests/Concurrency/ParallelReservationTest.php` |
| T-12, T-13 | `tests/Unit/Service/PricingServiceTest.php` |
| T-14 | `tests/Unit/Service/RefundServiceTest.php` |
| T-15 | `tests/Integration/ReportServiceTest.php` |
| Güvenlik (CSRF, rol, XSS, oturum zaman aşımı, arka plan isteklerinde 401, bozuk kodlanmış girdi) | `tests/Integration/WebTest.php`, `tests/Integration/AuthServiceTest.php`, `tests/Integration/PhotoServiceTest.php` |
| JSON API, çıkış, form etiketleri (NFR-12) | `tests/Integration/WebTest.php` |
| Hata dalları (NFR-16), sahte (stub) depo ile geçersiz geçiş | `tests/Integration/ReservationServiceRulesTest.php` |
| İlan/oda yönetimi, filtre ve sıralama, favori, moderasyon, şikâyet, bildirim | `tests/Integration/ManagementFeaturesTest.php` |
| Günlük ve denetim (NFR-10, NFR-17, NFR-18, T-11) | `tests/Integration/LoggingAndAuditTest.php` |
| Yedekleme (NFR-09) | `tests/Integration/BackupServiceTest.php` |
| MySQL kilit, kısıt ve migration (Aşama 3) | `tests/Integration/MySqlStorageTest.php` |
| Mimari kurallar (katman atlama yok, framework yok) | `tests/Unit/ArchitectureTest.php` |
| SRS sayısal kararları, saat dilimi | `tests/Unit/Support/SettingsTest.php` |

Tüm eşleme (kullanıcı hikâyeleri dahil): [izlenebilirlik.md](izlenebilirlik.md) (`composer izlenebilirlik` ile yeniden üretilir).
### 12.5 JSON döndüren AJAX uç noktası (etkileşim standardı)

`GET /api/musaitlik?birim=2&giris=2026-11-20&cikis=2026-11-23&kisi=2` → `ApiController::availability` → `ReservationService::preview` (kural `BookingConflictService`'ten, fiyat `PricingService`'ten; rezervasyonla aynı hesap). İlan sayfası "Müsaitlik ve fiyatı gör" düğmesinde bu ucu `fetch` ile çağırır; sonuç `textContent` ile yerleştirilir (XSS'e kapalı), sayfa yenilenmez.

| Durum | Yanıt |
| --- | --- |
| Başarılı | `200 {"basarili":true,"musait":true,"gece":3,"geceler":[{"tarih","aciklama","tutar","metin"}],"konaklama_toplami","indirim","ek_kalemler","toplam","iptal_kosulu","alternatifler":[{"giris","cikis","metin"}]}` |
| Doğrulama hatası | `422 {"basarili":false,"hatalar":{"cikis":"Çıkış tarihi giriş tarihinden sonra olmalıdır."}}` |
| Bulunamadı / oturum / yoğunluk | `404` / `401` / `503 {"basarili":false,"hata":"..."}` (Kernel `/api/` altında hataları da JSON döndürür) |
| Bozuk kodlanmış (UTF-8 olmayan) girdi | `400 {"basarili":false,"hata":"..."}` |

Para alanları `"1080.00"` biçiminde metin (DECIMAL) ve `"1.080,00 TL"` biçiminde gösterim metni olarak iki kez verilir; JSON'da kayan nokta kullanılmaz (BR-25).

İkinci JSON ucu, kısmi yenileme için rezervasyon durumudur: `GET /api/rezervasyon/{no}/durum` (giriş gerekir; müşteri, ilgili ilan sahibi veya yönetici). Başarılıysa `200` ve bölüm 12.3'teki alanlar; oturum yoksa `401`, başkasının rezervasyonuysa `403`, numara yoksa `404`; hepsi `{"basarili":false,"hata":"..."}` biçimindedir.

### 12.6 Form hataları ve POST-Redirect-GET

- Başarılı her form gönderimi bir yönlendirmeyle biter (PRG) ve sonuç flash mesajla gösterilir; sayfa yenilense de işlem tekrarlanmaz. Rezervasyon formu ayrıca tek kullanımlık anahtar taşır (idempotency, FR-35).
- Tek formlu sayfalarda (kayıt, giriş, ilan, oda, fiyat, takvim, şikâyet, yorum, profil, parola sıfırlama, rezervasyon onayı) hata olunca sayfa `422` ile, alan bazlı mesajlarla ve girilen değerlerle yeniden gösterilir. Parola alanları güvenlik nedeniyle geri basılmaz.
- Bir sayfada çok sayıda satır içi form varsa (yönetici listeleri, ilan sahibinin ret nedeni, iptal nedeni) PRG korunur: `Controller::backWithInput` girilen değerleri ve alan hatalarını oturuma yazar (`Session::flashForm`), kullanıcıyı formun bulunduğu sayfaya (`donus`, filtre ve sayfa numarasıyla) yönlendirir; görünüm değeri ve hatayı yalnızca o satıra bir kez basar (`View::old`, `View::formErrors`).

### 12.7 Testlerde sahte (bellek içi) depo ve kural bozma deneyi

- Çekirdek problemin birim testleri dosyaya dokunmaz: `BookingConflictServiceTest` (çakışma) ve `PricingServiceTest` (dinamik fiyat) servisleri bellekte çalışan sahte depolarla kurar (`tests/Support/InMemory/`). Servisler yalnızca depo arayüzlerini bildiği için bu mümkündür (Repository deseni). İade (`RefundServiceTest`), durum makinesi, tarih aralığı ve para testleri zaten depo kullanmaz.
- Sahte deponun gerçeğiyle aynı davrandığı sözleşme testiyle kanıtlanır: `ReservationRepositoryContractTest` aynı testleri hem JSON deposunda hem sahte depoda çalıştırır (yarı açık aralık, engelleyen durumlar, koşullu güncelleme, UNIQUE gece).
- Servis ve deponun birlikte çalıştığı entegrasyon testleri her test için ayrı geçici klasörde (`sys_get_temp_dir()`) JSON deposu kurar; projenin `storage/data` dosyaları hiçbir testte açılmaz. Eşzamanlılık testleri dosya kilidini sınadıkları için bilerek gerçek (geçici) dosya kullanır.
- Saat testlerde sabittir (`FrozenClock`, 1 Kasım 2026 10:00); süre dolumu saniyesi saniyesine sınanır.
- Testlerin kuralı gerçekten ölçtüğü `php bin/kural-boz.php` ile gösterilir: önemli kurallar kaynak kodda geçici olarak bozulur, kırılan testler kaydedilir, dosya geri yüklenir. Sonuç: [kural-bozma-deneyi.md](kural-bozma-deneyi.md).

### 12.8 HTTP hata eşlemesi, hız sınırı ve sıfırlama adresi (15.12.2026, `docs/guvenlik.md` #23, #29, #48)

HTTP eşlemesi (`Kernel::dispatch`): doğrulama 422, yetki 403, bulunamadı 404, çakışma / geçersiz geçiş / fiyat değişti 409, CSRF 419, **hız sınırı aşıldı 429 (`Retry-After` başlığı, saniye)**, yoğunluk / depo / posta 503, diğerleri 500. `/api/` ve `/parca/` isteklerinde 429 da aynı JSON / kısa bölüm biçimindedir.

- **Hız sınırı (NFR-15, H-13):** Kernel, POST isteğini CSRF denetiminden sonra, rota yetki denetiminden önce sayar (`RATE_LIMITED_POSTS`: `/giris` → `giris`, `/kayit` → `kayit`, `/parola-sifirla` → `sifre_sifirlama`, `/rezervasyon` → `rezervasyon`). Sabit pencere sayacı `RateLimiter` (servis, yalnızca `RateLimitStoreInterface` ve `ClockInterface` bilir); depo `FileRateLimitStore` kova başına `storage/ratelimit/<kova>.json` yazar (`flock`), anahtar IP'nin gizli tuzlu HMAC-SHA256 özetidir (takma adlı; tuz `storage/ratelimit/tuz.key`), IPv6 /64 önekine indirgenir, kova başına kayıt sayısı `hiz_siniri_kova_tavan` ile sınırlıdır, yazma `.tmp` + `rename()` ile atomiktir ve `bin/gorev.php` süresi dolanları ayrıca temizler (`purge`). Depo `src/Support/` altındadır, `src/Repository/` altında değildir: ER'de tablo yoktur ve `ArchitectureTest` oradaki her arayüz için Json ve MySql uygulaması ister; iki depo kipinde de aynı dosya deposu kullanılır (`Container::rateLimitStore()`). Depo yazılamazsa 503 verilir, sınır sessizce atlanmaz. IP yalnızca `REMOTE_ADDR`'dan okunur (`X-Forwarded-For` sahteleştirilebilir); ters vekil arkasında tüm istekler tek IP görünür. Sınırlar `config/app.php` `hiz_siniri`, dizin `rate_limit_dir`. `/api/` altında sınırlı POST yolu yoktur; 429'un JSON dalı bugün tetiklenmez.
- **Sıfırlama adresi (FR-04, H-12):** e-postadaki mutlak adres `Settings::appUrl` (`app_url`, `EVOTEL_APP_URL`) değerinden `AuthController` yapıcısına verilir; `Host` başlığı kullanılmaz. `app_url` yalnızca köken olarak alınır (yol atılır; klasör yolu `View::url` basePath'inden gelir); WAMP'ta `http://localhost` verilir.
- **Günlük (NFR-10, H-14):** `Logger` boyuta göre döndürür; `LogAlertService` (`bin/gorev.php` içinden) eşik aşımında yöneticilere `gunluk_uyari` bildirimi yazar, son uyarı zamanı `storage/logs/uyari-durumu.txt` dosyasındadır (denetim `.lock` kilidi altında yürür; döndürmede `rename` başarısızsa zincir kaydırılmaz) (ER'ye tablo eklenmedi).

## 13. Aşama 3 Uygulaması (PDO + MySQL)

Aşama 2'de veriler JSON dosyalarında tutuldu. Aşama 3'te aynı Repository arayüzlerinin MySQL uygulaması **varsayılan depo** oldu (127.0.0.1:3306, kullanıcı root, parola boş, veritabanı `evotel`); JSON deposu `EVOTEL_STORAGE=json` ile seçilebilir. Yeni dosyalar: `database/schema.sql` (birleşik şema), `database/ornek-veri.sql` (örnek veri), `docs/veritabani.md` (indeks gerekçesi, EXPLAIN, eşzamanlılık). Servis, controller ve görünümlerde hiçbir değişiklik yoktur; seçim tek yerde yapılır:

```php
// src/Core/Container.php
return $this->repository(ReservationRepositoryInterface::class, JsonReservationRepository::class, MySqlReservationRepository::class);
```

### 13.1 Bileşenler

| Bileşen | Görevi |
| --- | --- |
| `MySqlDatabase` | PDO bağlantısı (`ATTR_EMULATE_PREPARES=false`: gerçek hazırlıklı ifadeler), `transaction()`, `select/one/execute/insert`, MySQL 1062 → `UniqueConstraintException`, 1205/1213 → en çok 2 yeniden deneme → `BusyException` |
| `MySqlTransactionManager` | `TransactionManagerInterface` (BEGIN / COMMIT / ROLLBACK) |
| `MySql*Repository` (17 sınıf) | Aynı arayüzler; satır ⇄ model dönüşümü modellerin `fromArray/toArray` metotlarıyla (sütun adları JSON ile aynı) |
| `Migrator` + `bin/migrate.php` | `database/migrations/*.sql` dosyalarını sırayla bir kez uygular (`schema_migrations`), `--fresh`, `--seed` |
| `MySqlDataSnapshot` | Yedek ve geri yükleme (NFR-09); JSON ile aynı biçim, depolar arası taşınabilir |

### 13.2 Çift rezervasyon güvencesi (SRS 4.5) MySQL'de

| Güvence katmanı | MySQL karşılığı |
| --- | --- |
| 1. Uygulama kuralı | Değişmedi: `BookingConflictService::assertAvailable` |
| 2. İşlem + birim kilidi | `ReservationService::create` işlemin ilk adımında `lockUnit()` çağırır → `SELECT id FROM bookable_units WHERE id = ? FOR UPDATE`. Aynı birime gelen istekler (aynı formun çift gönderimi dahil) sırayla ilerler; farklı birimler birbirini beklemez. Yalıtım düzeyi READ COMMITTED: kilidi alan işlem, kilidi bırakan işlemin yazdıklarını görür. |
| 3. Veri kısıtı | `UNIQUE (unit_id, night_date)` (`003_rezervasyonlar.sql`); bileşik FK `(reservation_id, unit_id)` gece–rezervasyon tutarlılığını korur |
| Kilit zaman aşımı | `innodb_lock_wait_timeout = 5` (NFR-13); 1205 / 1213 hatasında işlem geri alınır, en çok 2 kez yeniden denenir, sonra "yoğunluk" mesajı |
| Koşullu güncelleme | `UPDATE reservations SET status = ? ... WHERE id = ? AND status = ?`; `rowCount() === 1` değilse çakışma |

Doğrulama: `tests/Integration/MySqlStorageTest.php` (satır kilidinin ikinci bağlantıyı `NOWAIT` ile durdurması, kilit zaman aşımında 3 deneme, UNIQUE ve CHECK kısıtları, iki bağlantıda koşullu güncelleme) ve aynı 50 süreçli eşzamanlılık testlerinin MySQL'de koşması; SRS 4.8 gereği bir test uygulama kontrolü kapalıyken de koşar (`testT05bWithAppChecksDisabled...`: yalnızca UNIQUE kısıtıyla 50 istekten 1'i başarılı).

### 13.3 Şema (3NF) ve migration dosyaları

| Dosya | Tablolar |
| --- | --- |
| `001_kullanicilar.sql` | users, login_attempts, password_reset_tokens |
| `002_ilanlar.sql` | properties, bookable_units, amenities, property_amenities, photos, calendar_entries, price_rules, pricing_rules |
| `003_rezervasyonlar.sql` | reservations, reservation_nights, reservation_charges, payments |
| `004_etkilesim.sql` | reviews, favorites, notifications, complaints, audit_logs |
| `005_gelismis.sql` | Tablo yok: 3 görünüm, `sp_doluluk_gelir_raporu`, 3 tetikleyici, `ev_temizlik` olayı (NFR-20; Bölüm 3 "Türetilmiş nesneler") |
| `006_analiz_indeksleri.sql` | Tablo yok: `ix_reservations_checkin` indeksi (FR-47 analiz sorguları) |

InnoDB ve utf8mb4; para alanları `DECIMAL(10,2)`; enum alanları `ENUM`; kısıtlar: `CHECK (check_out > check_in)`, `CHECK (rating BETWEEN 1 AND 5)`, `CHECK (refund_amount <= amount)`. Rastgele/teknik anahtarlar (`reservation_no`, `idempotency_key`, `token_hash`, `file_name`) `ascii_bin` ile büyük-küçük harf duyarlıdır. Sütun boyutları servis doğrulamalarıyla eşittir (ör. ad 50, ilan adı 120, adres 255, neden metinleri 500); böylece MySQL'de "Data too long" hatası yerine anlaşılır doğrulama mesajı gösterilir.

### 13.4 JOIN'li rapor sorgusu

`ReservationRepositoryInterface::reportRows()` doluluk ve gelir raporunun veri kaynağıdır (FR-30, BR-30):

```sql
SELECT r.id, r.unit_id, r.status, r.check_in, r.check_out,
       COALESCE(SUM(CASE WHEN p.status IN (?, ?, ?) THEN p.amount ELSE 0 END), 0) AS paid,
       COALESCE(SUM(CASE WHEN p.status IN (?, ?, ?) THEN p.refund_amount ELSE 0 END), 0) AS refunded
FROM reservations r
JOIN bookable_units u ON u.id = r.unit_id
JOIN properties pr ON pr.id = u.property_id
LEFT JOIN payments p ON p.reservation_id = r.id
WHERE r.check_in < ? AND r.check_out > ? [AND pr.owner_id = ?]
GROUP BY r.id, r.unit_id, r.status, r.check_in, r.check_out
```

`ReportService` ilan, birim, oda tipi ve ay kırılımlarını bu satırlardan hesaplar. JSON deposu aynı birleştirmeyi bellekte yapar; iki uygulama aynı testle doğrulanır (`ReportServiceTest`). İstemcide denemek için ilan bazında özetle birlikte bağımsız hali: `database/sorgular/doluluk-gelir-raporu.sql`.

### 13.5 Verilen kararlar

| Konu | Karar | Gerekçe |
| --- | --- | --- |
| Varsayılan depo | MySQL (`EVOTEL_STORAGE` verilmezse); JSON `EVOTEL_STORAGE=json` ile | Aşama 2'de varsayılan JSON'du (ders kuralı: o aşamada veritabanı yok). Final teslimde varsayılan MySQL yapıldı (GitHub #77); JSON, veritabanı kurmadan çalıştırmak için alternatif olarak kaldı. Testlerin kendi varsayılanı `EVOTEL_TEST_STORAGE=json` olarak kalır. |
| Kilidin yeri | Birim kilidi `create()` işleminin ilk adımı, idempotency kontrolünden önce | Aynı formun iki gönderimi MySQL'de de sırayla ilerler; ikincisi ilk kaydı bulur ve "zaten oluşturuldu" der (A4). |
| Yalıtım düzeyi | READ COMMITTED | REPEATABLE READ'de işlem kilitten önce düz bir okuma yaptıysa sonraki okumalar o eski görüntüyü görür ve kilidi bırakan işlemin yazdığı rezervasyonu kaçırabilir. READ COMMITTED'da her okuma son işlenmiş veriyi görür; kilit + taze okuma kuralın doğru çalışmasının şartıdır. Yedek alma ise tek seferlik REPEATABLE READ işlemle tutarlı görüntü alır. |
| Ekle-veya-güncelle | `INSERT ... ON DUPLICATE KEY UPDATE col = ?` (değer yeniden bağlanır) | MySQL 8'de kullanımdan kalkan `VALUES()` işlevine ve MariaDB'de olmayan satır takma adına gerek kalmaz. |
| Test veritabanı | Ayrı `evotel_test`; adı `_test` ile bitmeyen veritabanında testler çalışmaz | Testler her seferinde tabloları boşaltır; gerçek veri korunur. |
| Testlerde boşaltma | Yalnızca dolu tablolar `DELETE` + `AUTO_INCREMENT = 1` | `TRUNCATE` her tabloyu yeniden oluşturduğu için 135 testte 84 sn → 19 sn. |

### 13.6 SRS v2.4 ile eklenen gereksinimler

| Kod | Konu | Nerede |
| --- | --- | --- |
| FR-47 | Gelişmiş yönetici analizleri (RANK, LAG, NTILE) | Bölüm 14.1–14.3; `src/Service/AnalyticsService.php`, `src/Repository/{Json,MySql}/…AnalyticsRepository.php`, `views/reports/analiz.php`, `database/sorgular/analiz-*.sql` |
| NFR-20 | Veritabanı düzeyinde bütünlük savunması ve nesneler | Bölüm 3 "Türetilmiş nesneler (ER dışında)", Bölüm 14.4; `005_gelismis.sql`, `006_analiz_indeksleri.sql` |
| NFR-21 | Örnek verinin tekrarlanabilirliği | Bölüm 14.5; `src/Seed/` |

## 14. Aşama 3 genişletmesi: analizler ve veritabanı nesneleri

Bu bölüm SRS v2.4'te eklenen FR-47, NFR-20 ve NFR-21'in tasarımıdır. Bölüm 12 (Aşama 2) tarihsel kalır. ER diyagramı değişmedi (Bölüm 3).

### 14.1 Analiz katmanı sınıf diyagramı

Katman kuralı aynıdır: `AdminController` yalnızca `AnalyticsService`'i, servis yalnızca `AnalyticsRepositoryInterface`'i bilir. Pencere fonksiyonları (RANK, LAG, NTILE) depoda çalışır; oranlar ve sıralama kuralları serviste hesaplanır, böylece JSON ve MySQL aynı sonucu verir.

```mermaid
classDiagram
    class AdminController {
        +report(Request) Response
    }
    class AnalyticsService {
        -int minReservations
        -int topLimit
        -int trendMonths
        -int maxDays
        +build(DateTimeImmutable from, DateTimeImmutable to) AnalyticsReport
        +changeBp(int current, ?int previous) ?int
        +rateBp(int part, int total) int
    }
    class AnalyticsRepositoryInterface {
        <<interface>>
        +cityPerformance(DateRange period) CityPerformance[]
        +monthlyTrend(DateTimeImmutable firstMonth, int months) MonthlyTrendPoint[]
        +propertyCancellations(DateRange period, int minReservations) PropertyCancellationCount[]
        +customerSegments(DateRange period, int limit) CustomerSegment[]
    }
    class JsonAnalyticsRepository {
        -ntile(position, total) int
    }
    class MySqlAnalyticsRepository
    class Settings {
        +int analysisMinReservations
        +int analysisTopN
        +int analysisTrendMonths
    }
    class AnalyticsReport {
        +DateTimeImmutable from
        +DateTimeImmutable to
        +CityPerformance[] cities
        +MonthlyTrendRow[] trend
        +PropertyCancellationRow[] cancellations
        +CustomerSegment[] customers
    }
    class MonthlyTrendRow {
        +?int changeBp
    }
    class PropertyCancellationRow {
        +int cancelBp
        +int rejectBp
    }
    class CityPerformance {
        +string city
        +int netRevenue
        +int rank
    }
    class MonthlyTrendPoint {
        +int netRevenue
        +int previousNetRevenue
    }
    class PropertyCancellationCount {
        +int total
        +int cancelled
        +int rejected
        +int expired
    }
    class CustomerSegment {
        +int totalSpent
        +int quartile
    }

    AdminController --> AnalyticsService
    AnalyticsService --> AnalyticsRepositoryInterface
    JsonAnalyticsRepository ..|> AnalyticsRepositoryInterface
    MySqlAnalyticsRepository ..|> AnalyticsRepositoryInterface
    AnalyticsService ..> AnalyticsReport : üretir
    AnalyticsReport o-- MonthlyTrendRow
    AnalyticsReport o-- PropertyCancellationRow
    AnalyticsReport o-- CityPerformance
    AnalyticsReport o-- CustomerSegment
    AnalyticsRepositoryInterface ..> CityPerformance
    AnalyticsRepositoryInterface ..> MonthlyTrendPoint
    AnalyticsRepositoryInterface ..> PropertyCancellationCount
    AnalyticsRepositoryInterface ..> CustomerSegment
    Settings ..> AnalyticsService : analiz_* değerleri Container ile verilir
```

`Settings` değerleri `config/app.php` anahtarlarından gelir: `analiz_min_rezervasyon` (3), `analiz_ilk_n` (10), `analiz_trend_ay` (12); dönem sınırı `report_max_days` (731). Depo seçimi `Container::analytics()` içinde tek yerdedir. Oranlar baz puan (`int`, 10000 = %100) olarak tutulur; float yoktur.

### 14.2 Yönetici rapor isteği

```mermaid
sequenceDiagram
    actor Y as Yönetici
    participant R as Router (config/routes.php)
    participant C as AdminController
    participant RS as ReportService
    participant AS as AnalyticsService
    participant AR as AnalyticsRepositoryInterface
    participant V as views/reports/report.php + analiz.php

    Y->>R: GET /yonetim/rapor?baslangic=&bitis=
    R->>R: oturum ve yönetici rolü denetimi (403 / 401)
    R->>C: report(Request)
    C->>RS: build(null, from, to)
    RS-->>C: doluluk ve gelir raporu
    C->>AS: build(from, to)
    AS->>AS: dönem denetimi (bitiş >= başlangıç, en çok 731 gün)
    AS->>AR: cityPerformance(period)
    AS->>AR: monthlyTrend(firstMonth, trendMonths)
    AS->>AR: propertyCancellations(period, minReservations)
    AS->>AR: customerSegments(period, topLimit)
    AR-->>AS: okuma modelleri (RANK / LAG / NTILE uygulanmış)
    AS-->>C: AnalyticsReport (oranlar ve sıralama serviste)
    C->>V: render(report, analytics)
    V-->>Y: HTML (her çıktı e() ile kaçışlı)
```

Geçersiz dönemde `ValidationException` yakalanır; `AdminController::report` bu durumda ayın başı–sonu varsayılanıyla yeniden kurar ve hata mesajını gösterir. Analizler yalnızca yönetici raporunda gösterilir; ilan sahibi raporunda (`/panel/rapor`) yoktur.

### 14.3 Dört analiz ve gelir tanımı

Her sorgunun okunabilir hâli `database/sorgular/analiz-*.sql` dosyasındadır; `MySqlAnalyticsRepository` aynı sorguyu `?` parametreleriyle çalıştırır, `JsonAnalyticsRepository` bellekte aynı sonucu üretir (eşitlik `MySqlAnalyticsTest` ve JSON'daki depo testiyle denetlenir).

| Analiz | Pencere fonksiyonu / yöntem | Girdi → çıktı | Sıralama |
| --- | --- | --- | --- |
| Şehir bazlı performans (`analiz-sehir-performansi.sql`) | `RANK() OVER (ORDER BY net_gelir DESC)` | Şehir başına ilan sayısı (aktif + pasif), satılan gece (Onaylandı + Tamamlandı, dönemle kesişen), net gelir, gelir sırası | Sıra, eşitte şehir adı; eşit gelir aynı sırayı alır (1, 2, 2, 4) |
| Son N ay trendi (`analiz-aylik-trend.sql`) | `LAG(net_gelir) OVER (ORDER BY ay)`; aylar `WITH RECURSIVE` ile üretilir | Ay başına rezervasyon sayısı (girişi o ayda), net gelir, önceki ay geliri; rezervasyonsuz ay 0 ile gelir | Ay artan. Önceki aya değişim `AnalyticsService::changeBp`: ilk ay veya önceki gelir 0 ise tanımsız (`null`) |
| İlan bazında iptal / ret / süresi dolan (`analiz-iptal-ret-orani.sql`) | Pencere yok; `GROUP BY` + `HAVING COUNT(*) >= ?` | Girişi dönemde olan rezervasyonların ilan başına durum sayıları; en az `analiz_min_rezervasyon` rezervasyonu olan ilanlar | Serviste: iptal/toplam azalan (çapraz çarpımla), eşitte iptal sayısı, sonra ilan kimliği; ilk `analiz_ilk_n` |
| En çok harcayan müşteriler (`analiz-musteri-segmenti.sql`) | `NTILE(4) OVER (ORDER BY harcama DESC, musteri_id)` | Müşteri başına rezervasyon, tamamlanan konaklama, harcama, ilk/son giriş, çeyrek (1 = en çok harcayan); **e-posta gösterilmez**, yalnızca ad | Harcama azalan, eşitte müşteri kimliği; ilk `analiz_ilk_n`. Çeyrek tüm dönem müşterileri üzerinden hesaplanır, sonra ilk N alınır |

**Net gelir (BR-30)** her yerde aynıdır: girişi dönemde olan rezervasyonların tahsil edilen ödemeleri (`basarili`, `kismen_iade`, `iade_edildi`) eksi iadeler. Dönem yarı açıktır `[başlangıç, bitiş)`; arayüzdeki bitiş günü dahil olduğundan servis `bitiş + 1 gün` ile `DateRange` kurar. Ödemeler rezervasyon başına önce ayrı toplanır (`payments` alt sorgusu), böylece birden çok ödeme satırı JOIN'de rezervasyonu çoğaltmaz. Şehir net gelirlerinin toplamı `ReportService` toplam net gelirine eşittir (tüm ilan durumları gelire katılır).

### 14.4 Çift rezervasyona karşı katmanlar

CLAUDE.md Bölüm 2'deki üç katmanlı koruma aynen durur; durum tetikleyicisi (NFR-20) **dördüncü, ek** katmandır ve onların yerine geçmez.

```mermaid
flowchart TB
    A["İstek: POST /rezervasyon"] --> K1
    K1["1. Uygulama kuralı<br/>BookingConflictService::assertAvailable<br/>yarı açık aralık, tek kopya"] -->|çakışma yok| K2
    K1 -->|çakışma| R409["409 Çakışma + dolu geceler + en çok 3 alternatif"]
    K2["2. Transaction + birim satır kilidi<br/>lockUnit: SELECT ... FOR UPDATE<br/>READ COMMITTED, ilk adım"] -->|kilit alındı, taze okuma| K3
    K2 -->|kilit zaman aşımı| R503["503 Yoğunluk var (en çok 2 yeniden deneme)"]
    K3["3. Veri kısıtı<br/>UNIQUE (unit_id, night_date)<br/>reservation_nights"] -->|ihlal| R409
    K3 -->|COMMIT| OK["Rezervasyon + geceler + kalemler"]
    OK --> K4
    K4["4. Ek katman: trg_reservations_bu_durum<br/>izinsiz durum geçişi reddedilir<br/>(son durumdan çıkış yok)"]
```

Katman 1–3 rezervasyonun **oluşmasını** önler (çift gece kaydı olmaz); katman 4 oluşmuş rezervasyonun yaşam döngüsünü korur: uygulamayı atlayan doğrudan `UPDATE` ile iptal edilmiş rezervasyonu yeniden "onaylandı" yapmak (geceleri bırakılmışken çift rezervasyona yol açar) reddedilir. `trg_reservations_bu_fiyat` aynı biçimde BR-16'yı (tutar değişmezliği) korur.

### 14.5 Örnek veri üretimi ve kurulum yolları

| Parça | Görevi |
| --- | --- |
| `DemoSeeder` (`src/Seed/DemoSeeder.php`) | El yapımı demo: tüm roller (müşteri, ilan sahibi, yönetici), her rezervasyon durumu, tarihler bugüne göre. `run($synthetic = true)` içinde tek transaction; ardından `SyntheticDataSeeder` çağrılır |
| `SyntheticDataSeeder` (`src/Seed/SyntheticDataSeeder.php`) | Hacim: `Random\Randomizer` + `Mt19937`, sabit tohum `SyntheticDataSeeder::SEED` (20261215). Tutarlar `PricingService`, iadeler `RefundService` ile hesaplanır; aynı birimde geceler kesişmez (T-11); yorum yalnızca tamamlanmış konaklamadan gelir; fotoğraf üretilmez |
| Ayarlar (`config/app.php`) | `demo_ek_ilan` 80, `demo_ek_musteri` 600, `demo_ek_ilan_sahibi` 40, `demo_gecmis_gun` 1095 (yaklaşık 3 yıl), `demo_gelecek_gun` 180; testlerde miktar 0 |
| Bellek | `seed_memory_limit` 1G (`bin/migrate.php`, `bin/seed.php` yükseltir); senaryo adımında rezervasyonlar 20 birimlik gruplarla okunur (`UNIT_CHUNK`, veriyi etkilemez) |

**H-11 kuralı (NFR-21):** rastgele sayı çekilen bir dalın koşulu kurulum **saatine** bağlı olamaz, yalnızca gün sınırına (`today`, gece yarısı) bağlanır. Aksi hâlde aynı gün farklı saatte kurulumda Mt19937 akışı kayar ve sonraki tüm veri değişir (H-11: 12:04'te 10.319, 04:28'de 10.098 rezervasyon). Saate bağlı `now` yalnızca `min(..., now)` zaman damgası kıskacında veya koşulsuz çekimde kullanılır. Doğrulama: `tests/Integration/SyntheticDataSeederTest.php::testSeedResultDoesNotDependOnTheTimeOfDay`. Tarihler kurulum gününe göre kaydığı için "aynı veri" **döküm günü** için geçerlidir; `database/ornek-veri.sql` 15.12.2026'da alınmış sabit bir dökümdür.

Kurulum yolları (ikisi döküm gününde aynı veriyi verir; sonrasında tutarlılık denetimi `ConsistencyAuditService` ile yapılır, beklenen ihlal sayısı 0):

```mermaid
flowchart LR
    A["composer migrate:fresh"] --> M["Migrator: 001..006 sırayla"]
    M --> D["DemoSeeder::run"]
    D --> S["SyntheticDataSeeder::run"]
    S --> DB[("MySQL evotel")]
    B["mysql -u root &lt; database/schema.sql"] --> E["mysql -u root &lt; database/ornek-veri.sql"]
    E --> DB
```

### 14.6 Verilen kararlar

| Karar | Seçenekler | Gerekçe |
| --- | --- | --- |
| Silme tetikleyicisi FK denetimi ölçütlü (`@@SESSION.foreign_key_checks = 1` iken reddeder) | (a) her `DELETE` reddedilir; (b) yalnızca FK denetimi açıkken reddedilir; (c) tetikleyici yok, yalnızca uygulama | (a) yedek geri yükleme, örnek veri içe aktarma ve test boşaltmayı da engellerdi (`FOREIGN_KEY_CHECKS = 0` ile çalışırlar). (b) normal oturumdaki kazara silmeyi durdurur, bakım işlemlerine dokunmaz; kesin engel değildir, son savunma gibi sunulmaz. (c) uygulamayı atlayan doğrudan SQL'e karşı hiçbir şey kalmazdı |
| Olay `ev_temizlik` rezervasyon durumlarına dokunmaz | (a) süresi dolan bekletmeleri olay `suresi_doldu` yapar; (b) olay yalnızca jeton ve giriş kilidi temizler | Durum geçişi denetim kaydı, bildirim ve iade gerektirir; bunlar uygulamadadır (`bin/gorev.php`). Olay bunları atlar ve durum tetikleyicisini anlamsız kılardı. (b) seçildi; zamanlayıcı kapalıysa yalnızca eski satırlar birikir |
| Analiz eşikleri `config/app.php`'de (`analiz_min_rezervasyon`, `analiz_ilk_n`, `analiz_trend_ay`) | (a) servis/SQL içinde sabit sayı; (b) ayar dosyası | Sayısal ayarlar koda gömülmez (CLAUDE.md Bölüm 4); `Settings` → `Container` → `AnalyticsService` kurucusu. Servis varsayılanları (3, 10, 12) ayarlarla aynıdır |
| Şehirler ikili (büyük/küçük harf ve aksan duyarlı) gruplanır: `GROUP BY pr.city COLLATE utf8mb4_bin` | (a) MySQL'in varsayılan karşılaştırması (`izmir` = `İzmir`); (b) ikili | JSON deposu PHP dizi anahtarıyla zaten ikili gruplar; varsayılan karşılaştırmada iki depo farklı sonuç verirdi (FR-47: aynı sonuç). `izmir` ile `İzmir` bu nedenle iki ayrı satırdır (SQL dosyasının başındaki not) |
| Taslak ilan filtresi: ilan sayısı yalnızca `aktif` ve `pasif` ilanları sayar; **gelir** tüm ilan durumlarını kapsar | (a) her şeyi sayma; (b) hepsini süz; (c) sayıda süz, gelirde süzme | Taslak ve kaldırılmış ilan "ilan sayısı"nı şişirmemeli; ama kaldırılmış ilanın geçmiş geliri gerçektir ve `ReportService` toplamıyla (şehir toplamı = rapor toplamı) tutarlı kalmalıdır. (c) seçildi |
| Hız sınırı sayacı MySQL tablosunda değil dosyada (15.12.2026) | (a) yeni tablo; (b) `login_attempts` genişletmek; (c) `storage/ratelimit/` dosyaları | ER bağlayıcıdır (20 tablo, tablo eklenmez); (c) seçildi. Tek sunucu varsayılır; ayrıntı Bölüm 12.8 |
| Net gelir girişe göre (BR-30) | (a) ödeme tarihine göre; (b) giriş tarihine göre | Rapor (FR-30), `sp_doluluk_gelir_raporu` ve analizler aynı tanımı kullanır; tek tanım, tek toplam |
| Oranlar serviste, SQL'de değil | (a) SQL'de yüzde; (b) depo sayar, servis hesaplar | Depo "iş kuralı içermez" kuralı; JSON ve MySQL aynı sonucu vermek zorunda; sıfıra bölme ve yuvarlama tek yerde (`Money::roundDiv`, baz puan) |
| **Açık nokta:** 006 indeksi aylık trendi yavaşlattı | (a) indeksi kaldır; (b) indeksi koru, trend sorgusunu tek aralık taramasına yaz; (c) bırak | Ölçüm (`docs/veritabani.md` 8.6): aylık trend 138 → 213 ms, çünkü optimize edici 12 ay için 12 ayrı aralık denetimi seçiyor; müşteri segmenti ve iptal/ret sorgularında satır sayısı 26.863 → 726'ya düştü. İndeks üç sorgu için yararlı olduğundan kaldırılmadı. Önerilen çözüm (b): `WHERE check_in >= ilk_ay AND check_in < son_ay` + aya göre `GROUP BY`. **Tek aralık taramasıyla güncellendi** (`database/sorgular/analiz-aylik-trend.sql`); ayrıntı `docs/veritabani.md` 8.6 |
