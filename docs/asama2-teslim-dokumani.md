# Aşama 2 Kapsamlı Teknik Teslim Dokümanı
## Plan–Kod Eşlemesi, Use Case'ler, Arayüzler, Analiz Sonuçları, Test Haritası ve Yapay Zekâ Düzeltmeleri

- **Proje:** Proje 12 — EvOtel (Otel / Kiralık Ev Rezervasyon Sistemi)
- **Ders / Kurum:** PHP Programlama, Gümüşhane Üniversitesi
- **Ekip:** Kaan Şahin (Proje Yöneticisi), Utku Camuzcu (Mimar), Onur Akbalık (Arayüz & Dokümantasyon), İrem Ablak (Veritabanı & Test)
- **Aşama:** Aşama 2 — Veritabanısız Çalışan Prototip (JSON Depo + PHP 8.2+, Frameworksüz)
- **Belge Tarihi:** 22.11.2026
- **Tamamlayıcı Süreç Belgesi:** [surec-raporu.md](surec-raporu.md) (haftalık iş akışı, mimari kararlar, ekip katkıları, PR izi ve Aşama 3 geçiş planı)
- **Kaynak Belgeler:** [srs.md](srs.md) (v2.3), [tasarim.md](tasarim.md), [izlenebilirlik.md](izlenebilirlik.md), [kural-bozma-deneyi.md](kural-bozma-deneyi.md), [hata-kayitlari.md](hata-kayitlari.md), [surec-raporu.md](surec-raporu.md), [ai-gunlugu.md](ai-gunlugu.md)

---

## İçindekiler

1. [Planlanan Mimari ve Fonksiyon → Dosya Eşlemesi](#1-planlanan-mimari-ve-fonksiyon--dosya-eşlemesi)
2. [Kullanıcı Hikâyeleri (US) ve Kullanım Senaryoları (Use Case) → Kod Eşlemesi](#2-kullanıcı-hikâyeleri-us-ve-kullanım-senaryoları-use-case--kod-eşlemesi)
3. [Planlanan ve Uygulanan Arayüzler (Sayfa Haritası, Görünümler ve Kısmi Yenileme)](#3-planlanan-ve-uygulanan-arayüzler-sayfa-haritası-görünümler-ve-kısmi-yenileme)
4. [Yapılan Analizler, Yöntemler ve Somut Sonuçlar](#4-yapılan-analizler-yöntemler-ve-somut-sonuçlar)
5. [Test Haritası: Hangi Test Dosyası Neyi Test Ediyor?](#5-test-haritası-hangi-test-dosyası-neyi-test-ediyor)
6. [Yapay Zekâ Kullanımı, Hataları ve Yapılan Düzeltmeler](#6-yapay-zekâ-kullanımı-hataları-ve-yapılan-düzeltmeler)

---

## 1. Planlanan Mimari ve Fonksiyon → Dosya Eşlemesi

Aşama 1'de hazırlanan `docs/srs.md` ve `docs/tasarim.md` belgelerinde planlanan tüm çekirdek problemler, tasarım desenleri ve katmanlı mimari (`public/index.php` → `Kernel` → `Router` → `Controller` → `Service` → `RepositoryInterface` → `Json*Repository` → `View`) aşağıdaki dosya ve fonksiyonlarla gerçekleştirilmiştir.

### 1.1 Çekirdek Problemler ve Tasarım Desenleri → Dosya / Fonksiyon Eşlemesi

| Planlanan Çekirdek Problem / Desen | SRS / Tasarım Kodu | Dosya Yolu | Sorumlu Sınıf ve Ana Fonksiyonlar |
| --- | --- | --- | --- |
| **ÇP-1: Tarih Aralığı Çakışması & Yarı Açık Aralık `[giriş, çıkış)`** | BR-11, BR-12, BR-13, FR-11, FR-18, FR-36 | `src/Support/DateRange.php`<br>`src/Service/BookingConflictService.php` | `DateRange::fromStrings()`, `overlaps()`, `nightDates()`, `containsNight()`, `overlapNights()`, `shift()`<br>`BookingConflictService::isBlocking()`, `dateErrors()`, `validate()`, `conflictingReservations()`, `closedNights()`, `isAvailable()`, `assertAvailable()`, `unavailableNights()`, `reserveNights()`, `expireStaleHolds()`, `suggestAlternatives()`, `nightStatuses()` |
| **ÇP-1B: Çift Rezervasyon Önleme & Atomik JSON Depo** | FR-18, FR-33, FR-35, NFR-05, T-05..T-10 | `src/Service/ReservationService.php`<br>`src/Repository/Json/JsonDatabase.php`<br>`src/Repository/Json/JsonReservationRepository.php`<br>`src/Repository/Json/JsonSchema.php` | `ReservationService::create()` (`lockUnit` → `idempotency_key` → `assertAvailable` → `createWithNights`)<br>`JsonDatabase::transaction()` (`flock LOCK_EX`), `insert()`, `update()`, `delete()`, `commit()` (`.tmp` + `.journal.json` + `rename`), `assertUnique()`<br>`JsonReservationRepository::findOverlapping()`, `createWithNights()`, `updateStatusIf()`, `releaseNights()`, `lockUnit()`<br>`JsonSchema::tables()` (`UNIQUE(unit_id, night_date)`) |
| **ÇP-2: Sezonluk Dinamik Fiyatlandırma (Strategy Deseni)** | FR-14, FR-43, FR-44, BR-23..BR-26, T-12, T-13 | `src/Service/PricingService.php`<br>`src/Service/Pricing/PricingStrategyInterface.php`<br>`src/Service/Pricing/BaseRateStrategy.php`<br>`src/Service/Pricing/SeasonalStrategy.php`<br>`src/Service/Pricing/WeekendStrategy.php`<br>`src/Service/Pricing/LongStayDiscountStrategy.php`<br>`src/Service/Pricing/NightPrice.php`<br>`src/Support/Money.php` | `PricingService::quote()`<br>`BaseRateStrategy::apply()`, `SeasonalStrategy::apply()`, `WeekendStrategy::apply()`, `LongStayDiscountStrategy::apply()`<br>`NightPrice::isWeekend()`, `description()`<br>`Money::roundDiv()`, `percent()`, `applyFactors()`, `format()` (kuruş tam sayı aritmetiği) |
| **ÇP-3: İptal Politikası ve İade Hesabı (Strategy + Factory Deseni)** | FR-17, FR-45, BR-17, BR-18, BR-27..BR-29, T-14 | `src/Service/RefundService.php`<br>`src/Service/Refund/CancellationPolicyInterface.php`<br>`src/Service/Refund/CancellationPolicyFactory.php`<br>`src/Service/Refund/FlexiblePolicy.php`<br>`src/Service/Refund/ModeratePolicy.php`<br>`src/Service/Refund/StrictPolicy.php` | `RefundService::policyFor()`, `quoteCustomerCancellation()`, `fullRefund()`<br>`CancellationPolicyFactory::for()`<br>`FlexiblePolicy::refundPercent()`, `ModeratePolicy::refundPercent()`, `StrictPolicy::refundPercent()` |
| **ÇP-4: Rezervasyon Durum Makinesi (State Deseni)** | FR-15, BR-12, T-02 | `src/Service/ReservationStateMachine.php`<br>`src/Service/State/ReservationState.php`<br>`src/Service/State/{Pending,Confirmed,Cancelled,Rejected,Expired,Completed}State.php` | `ReservationStateMachine::transition()`<br>`ReservationState::of()`, `canTransitionTo()`, `isFinal()`, `holdsNights()`, `allowedNext()` |
| **Repository Deseni + Dependency Injection** | NFR-08, NFR-11, Tasarım 5.1 | `src/Repository/*.php` (19 arayüz: 17 `*RepositoryInterface` + `TransactionManagerInterface` + `DataSnapshotInterface`)<br>`src/Repository/Json/*.php` (21 sınıf: 17 `Json*Repository` + `JsonDatabase`, `JsonSchema`, `JsonTransactionManager`, `JsonDataSnapshot`)<br>`src/Core/Container.php` | `Container::repository()` (özel fabrika; JSON/MySQL seçim noktası), `tx()`, `dataSnapshot()`; tüm servisler kurucuda (`__construct`) somut sınıf yerine yalnızca arayüz ve `ClockInterface` alır. |
| **Front Controller (Ön Denetleyici) & Güvenlik** | FR-05, NFR-03, NFR-14, NFR-15 | `public/index.php`<br>`src/Core/Kernel.php`<br>`src/Router.php`<br>`config/routes.php`<br>`src/Core/Csrf.php`<br>`src/Core/Session.php`<br>`src/Core/Auth.php`<br>`src/helpers.php` | `Kernel::handle()`, `warningToException()`<br>`Router::get()`, `post()`, `match()`<br>`Csrf::token()`, `verify()`<br>`Session::start()`, `regenerate()`, `close()` (`session_write_close()`), `isTimedOut()`, `remainingSeconds()`, `flashForm()`, `takeForm()`<br>`Auth::user()`, `check()`, `hasRole()`, `login()`, `logout()`<br>`e()` (`htmlspecialchars` XSS kaçışı) |

---

### 1.2 Controller Katmanı (`src/Controller/` — 12 Dosya) — Rota ve Fonksiyon Eşlemesi

| Dosya | Fonksiyonlar (Metotlar) | Karşıladığı Rotalar (`config/routes.php`) ve Sorumluluk |
| --- | --- | --- |
| `src/Controller/Controller.php` | `render()`, `fragment()`, `redirect()`, `backWithInput()`, `returnPath()`, `flash()`, `user()`, `userId()`, `safePath()` | Ortak taban sınıf: şablon/parça çizimi, PRG yönlendirmesi, satır içi formlarda oturumla değer/hata taşıma, açık yönlendirme engeli. |
| `src/Controller/HomeController.php` | `index()` | `GET /` — Ana sayfa, öne çıkan ilanlar ve arama formu. |
| `src/Controller/AuthController.php` | `showLogin()`, `login()`, `register()`, `logout()`, `sessionStatus()`, `extendSession()`, `showForgot()`, `forgot()`, `showReset()`, `reset()` | `/giris`, `/kayit`, `/cikis`, `/parola-sifirla`, `/parola-sifirla/{token}`, `GET/POST /api/oturum` (60 dk oturum sayacı). |
| `src/Controller/PropertyController.php` | `search()`, `searchFragment()`, `show()`, `calendarFragment()`, `photo()` | `GET /ara`, `GET /parca/arama` (canlı arama), `GET /ilan/{id}`, `GET /parca/takvim` (5 sn kısmi yenileme), `GET /foto/{id}`. |
| `src/Controller/ApiController.php` | `availability()` | `GET /api/musaitlik` — JSON müsaitlik, dolu geceler (`H-01`), gecelik fiyat dökümü ve 3 alternatif tarih. |
| `src/Controller/ReservationController.php` | `preview()`, `store()`, `show()`, `statusJson()`, `pay()`, `cancelForm()`, `cancel()`, `index()` | `/rezervasyon/onizleme`, `POST /rezervasyon`, `/rezervasyonlarim`, `/rezervasyon/{no}`, `GET /api/rezervasyon/{no}/durum` (JSON kısmi yenileme), `/odeme`, `/iptal`. |
| `src/Controller/HostController.php` | `dashboard()`, `properties()`, `createProperty()`, `storeProperty()`, `editProperty()`, `updateProperty()`, `deleteProperty()`, `units()`, `saveUnit()`, `pricing()`, `savePricing()`, `photos()`, `savePhoto()`, `calendar()`, `saveCalendar()`, `reservations()`, `reservationsFragment()`, `approve()`, `reject()`, `report()` | `/panel`, `/panel/ilanlar`, `/panel/ilan/...` (oda, fiyat kuralları, fotoğraf), `/panel/takvim`, `/panel/rezervasyonlar`, `GET /parca/panel-rezervasyonlar`, `/onayla`, `/reddet`, `/panel/rapor` (+ `?csv=1`). |
| `src/Controller/AdminController.php` | `dashboard()`, `runTask()`, `users()`, `usersFragment()`, `setUserStatus()`, `properties()`, `removeProperty()`, `complaints()`, `updateComplaint()`, `reviews()`, `moderateReview()`, `report()`, `audit()` | `/yonetim`, `POST /yonetim/gorev`, `/yonetim/kullanicilar`, `GET /parca/kullanicilar` (canlı arama), `/yonetim/ilanlar`, `/yonetim/sikayetler`, `/yonetim/yorumlar`, `/yonetim/rapor`, `/yonetim/denetim`. |
| `src/Controller/ProfileController.php` | `edit()`, `update()`, `changePassword()`, `favorites()`, `toggleFavorite()`, `notifications()`, `markRead()`, `badgeFragment()` | `/profil`, `POST /profil/parola`, `/favoriler`, `POST /favori/{id}` (`fetch` düğme yenileme), `/bildirimler`, `GET /parca/bildirim-sayaci`. |
| `src/Controller/ReviewController.php` | `create()`, `store()` | `GET/POST /rezervasyon/{no}/yorum` — Tamamlanmış konaklama için tekil puan ve yorum. |
| `src/Controller/ComplaintController.php` | `index()`, `create()`, `store()` | `GET /sikayetlerim`, `GET/POST /sikayet` — İlan/rezervasyon şikâyeti oluşturma ve durum takibi. |
| `src/Controller/MailboxController.php` | `index()`, `show()` | `GET /posta-kutusu`, `GET /posta-kutusu/{ileti}` — Yalnızca yerel (`127.0.0.1`) simüle e-posta kutusu. |

---

### 1.3 Service Katmanı (`src/Service/` — 21 Ana Servis + Alt Paketler) — İş Mantığı Fonksiyon Eşlemesi

| Dosya | Temel Fonksiyonlar | Karşıladığı Gereksinimler |
| --- | --- | --- |
| `src/Service/AuthService.php` | `register()`, `login()`, `requestPasswordReset()`, `usableResetToken()`, `resetPassword()`, `changePassword()` | FR-01..FR-04, FR-31, NFR-02, NFR-15, H-02, H-09 |
| `src/Service/BookingConflictService.php` | `isBlocking()`, `dateErrors()`, `validate()`, `conflictingReservations()`, `closedNights()`, `isAvailable()`, `assertAvailable()`, `unavailableNights()`, `reserveNights()`, `expireStaleHolds()`, `expireHold()`, `suggestAlternatives()`, `nightStatuses()` | FR-10, FR-11, FR-18, FR-34, FR-36, BR-01..BR-04, BR-11..BR-15, BR-19, BR-22, H-01 |
| `src/Service/ReservationService.php` | `propertyIdOfUnit()`, `newIdempotencyKey()`, `preview()`, `create()`, `pay()`, `cancellationQuote()`, `cancelByCustomer()`, `approve()`, `reject()`, `cancelFutureReservationsOfProperty()`, `expireHolds()`, `completeStays()`, `viewFor()`, `listForCustomer()`, `listForHost()` | FR-12..FR-18, FR-23, FR-32..FR-40, BR-05..BR-08, BR-15..BR-20 |
| `src/Service/ReservationStateMachine.php` | `transition()` | FR-15, FR-41, BR-12 |
| `src/Service/PricingService.php` | `quote()` | FR-14, FR-44, BR-23..BR-26 |
| `src/Service/PriceRuleService.php` | `rulesFor()`, `addSeasonRule()`, `setWeekendRule()`, `addLongStayRule()`, `deletePriceRule()`, `addPricingRule()`, `deletePricingRule()` | FR-43, BR-23..BR-26, H-07 |
| `src/Service/RefundService.php` | `policyFor()`, `quoteCustomerCancellation()`, `fullRefund()` | FR-17, FR-45, BR-17, BR-18, BR-27..BR-29 |
| `src/Service/AvailabilityService.php` | `availableUnits()`, `monthCalendar()`, `setCalendarRange()` | FR-06, FR-10, FR-22, BR-22 |
| `src/Service/PropertyService.php` | `amenities()`, `search()`, `featured()`, `cards()`, `detail()`, `unitWithProperty()`, `listForOwner()`, `getOwned()`, `create()`, `update()`, `delete()`, `unitsOf()`, `saveUnit()`, `adminList()`, `ownerName()`, `removeByAdmin()` | FR-06..FR-09, FR-20, FR-21, FR-28, FR-38, FR-39, FR-42 |
| `src/Service/PhotoService.php` | `forProperty()`, `upload()`, `move()`, `delete()`, `file()` | FR-09, FR-46, NFR-19 |
| `src/Service/PaymentService.php` | `paidAmount()`, `refundedAmount()`, `hasCapturedPayment()`, `simulate()`, `refund()` | FR-37, FR-45, BR-05 |
| `src/Service/ReportService.php` | `build()`, `toCsvRows()` | FR-30, BR-30, AC-30 |
| `src/Service/ReviewService.php` | `create()`, `adminList()`, `moderate()` | FR-24, FR-25, BR-09, BR-10, BR-21 |
| `src/Service/ComplaintService.php` | `create()`, `forSender()`, `propertyOptions()`, `adminList()`, `update()` | FR-27, BR-10, H-04, H-10 |
| `src/Service/NotificationService.php` | `notify()`, `listForUser()`, `unreadCount()`, `markAllRead()` | FR-26 |
| `src/Service/FavoriteService.php` | `toggle()`, `propertyIds()` | FR-19 |
| `src/Service/UserService.php` | `find()`, `updateProfile()`, `search()`, `setStatus()` | FR-29, FR-31, BR-10 |
| `src/Service/AuditService.php` | `log()`, `paginate()` | FR-41, BR-10, NFR-18 |
| `src/Service/ConsistencyAuditService.php` | `violations()` | NFR-18, T-11, AC-22 |
| `src/Service/ScheduledTaskService.php` | `run()` | FR-34, FR-40 |
| `src/Service/BackupService.php` | `create()`, `createDailyIfMissing()`, `list()`, `restore()` | NFR-09 |
| `src/Service/Mail/{MailerInterface,FileMailer,FileMailbox,SmtpMailer}.php` | `send()`, `latest()`, `find()`, `probe()` | FR-04, H-03 |

---

### 1.4 HTTP Çekirdeği (`public/index.php`, `src/Router.php`, `src/Core/` — 8 Sınıf, `src/helpers.php`)

| Dosya | Temel Fonksiyonlar | Sorumluluk |
| --- | --- | --- |
| `public/index.php` & `config/routes.php` | Ön denetleyici başlatma (`display_errors=0`, `Container`, `Kernel::handle` → `Response::send`) | Tüm HTTP isteklerinin tek giriş noktası ve merkezi rota tanım tablosu. |
| `src/Router.php` | `get()`, `post()`, `match()` | Parametreli URL eşleştirme (`{id}`, `{no}`, `{token}`, `{ileti}`) ve HTTP yöntemi denetimi. |
| `src/Core/Kernel.php` | `handle()`, `warningToException()` | Rota/rol/CSRF denetimi, arka plan isteklerinin (`/parca/`, `GET /api/`) oturum zaman aşımı dışı tutulması, `$clockNow` paylaşımı, güvenlik başlıkları ve merkezi hata yakalama (`400/401/403/404/419/500`). |
| `src/Core/Container.php` | `tx()`, `dataSnapshot()`, tüm servis/depo/çekirdek üreteçleri, `controller()` | Bağımlılık enjeksiyonu (DI) kabı; depo motoru seçimi tek merkezde (`repository()`). |
| `src/Core/Request.php` | `isPost()`, `input()`, `query()`, `int()`, `nullableInt()`, `list()`, `file()`, `header()`, `isHttps()`, `isFromLoopback()`, `hasInvalidEncoding()`, `fullPath()` | İstek verilerinin güvenli tip dönüşümü, bozuk UTF-8 reddi (`400`) ve yerel erişim denetimi. |
| `src/Core/Response.php` | `send()` | HTTP durum kodu, başlık ve gövde yanıt nesnesi (HTML, parça, JSON, CSV, dosya akışı). |
| `src/Core/Session.php` | `start()`, `get()`, `set()`, `remove()`, `regenerate()`, `destroy()`, `close()`, `isTimedOut()`, `remainingSeconds()`, `timeoutSeconds()`, `touch()`, `flash()`, `flashForm()`, `takeForm()`, `takeFlashes()` | 60 dk sunucu taraflı oturum zaman aşımı, `session_write_close()` kilitsiz kısmi yenileme ve PRG form değer/hata taşıma. |
| `src/Core/Csrf.php` & `src/Core/Auth.php` | `Csrf::token()`, `verify()`; `Auth::user()`, `check()`, `hasRole()`, `login()`, `logout()` | Zamanlamaya dayanıklı CSRF koruması (`419`) ve oturum sabitleme önlemli kimlik/rol yönetimi. |
| `src/Core/View.php` & `src/helpers.php` | `share()`, `render()`, `partial()`, `url()`, `csrfField()`, `money()`, `date()`, `invalid()`, `old()`, `formErrors()`, `error()`, `linkify()`, `statusBadge()`, `stars()`, `selected()`, `checked()`; `e()` | Görünüm çizimi, XSS kaçışı, form değer/hata yardımcıları ve rozet/yıldız biçimleme. |

---

### 1.5 Veri Erişim (Repository) Katmanı (`src/Repository/` — 19 Arayüz, `src/Repository/Json/` — 21 Sınıf)

| Dosya / Arayüz → JSON Uygulaması | Temel Fonksiyonlar | Sorumluluk |
| --- | --- | --- |
| `JsonDatabase.php` & `JsonSchema.php` | `transaction()`, `select()`, `first()`, `insert()`, `update()`, `delete()`, `truncateAll()`, `inTransaction()`; `JsonSchema::tables()` | 20 JSON tablosunun tek dışlayıcı dosya kilidi (`flock LOCK_EX`), `.tmp` + `.journal.json` + atomik `rename()` ve `UNIQUE` kısıt motoru. |
| `TransactionManagerInterface` → `JsonTransactionManager` | `transactional()` | Servis katmanının somut depoyu bilmeden atomik işlem açması. |
| `DataSnapshotInterface` → `JsonDataSnapshot` | `exportTables()`, `importTables()` | Yedekleme (`BackupService`) ve JSON → MySQL veri aktarımı (`NFR-09`). |
| `ReservationRepositoryInterface` → `JsonReservationRepository` | `findById()`, `findByNumber()`, `findByIdempotencyKey()`, `numberExists()`, `findOverlapping()`, `findByCustomer()`, `findByUnits()`, `findExpiredHolds()`, `findConfirmedCheckedOutBy()`, `all()`, `createWithNights()`, `updateStatusIf()`, `releaseNights()`, `nightsOf()`, `allNights()`, `chargesOf()`, `lockUnit()`, `reportRows()` | Çekirdek rezervasyon, gece kilidi, yarı açık çakışma sorgusu, koşullu durum güncelleme ve rapor birleşimi. |
| `PropertyRepositoryInterface` & `BookableUnitRepositoryInterface` → `JsonPropertyRepository`, `JsonBookableUnitRepository` | `findById()`, `findByOwner()`, `findByStatus()`, `findByProperty()`, `all()`, `save()`, `amenityIdsOf()`, `setAmenities()` | İlan, birim ve olanak ilişkileri kalıcılığı. |
| `CalendarRepositoryInterface`, `PriceRuleRepositoryInterface`, `PricingRuleRepositoryInterface` → `Json*Repository` | `findForUnit()`, `upsert()`, `deleteForUnitDate()`, `findById()`, `findByProperty()`, `save()`, `delete()` | Takvim istisna/kapatma kayıtları, sezon/hafta sonu/uzun konaklama ve vergi/ek ücret kuralları. |
| Diğer 11 alan deposu (`User`, `LoginAttempt`, `PasswordResetToken`, `Amenity`, `Photo`, `Payment`, `Review`, `Favorite`, `Notification`, `Complaint`, `AuditLog`) | `find*()`, `all()`, `save()`, `add()`, `delete()`, `remove()`, `exists()`, `markUsedIfUnused()`, `invalidateForUser()`, `unreadCount()`, `markAllRead()`, `ratingSummaries()` | Hesap, kaba kuvvet kilidi, tek kullanımlık sıfırlama jetonu, fotoğraf, simüle ödeme, yorum, favori, bildirim, şikâyet ve denetim kayıtları. |

---

### 1.6 Model (39), DTO (13) ve İstisna (12) Katmanı

| Katman / Klasör | Dosya Sayısı | İçerik Özeti |
| --- | :---: | --- |
| **Varlık Modelleri & Enum'lar (`src/Model/`)** | 39 | **20 model sınıfı:** `User`, `LoginAttempt`, `PasswordResetToken`, `Property`, `BookableUnit`, `Amenity`, `Photo`, `CalendarEntry`, `PriceRule`, `PricingRule`, `Reservation`, `ReservationNight`, `ReservationCharge`, `ReservationRevenue`, `Payment`, `Review`, `Favorite`, `Notification`, `Complaint`, `AuditLog`.<br>**18 PHP 8.1+ `enum`:** `Role`, `UserStatus`, `PropertyType`, `PropertyStatus`, `BookingMode`, `CancellationPolicy`, `RoomType`, `UnitStatus`, `CalendarStatus`, `PriceRuleType`, `PricingRuleType`, `CalcMethod`, `ValueType`, `ChargeType`, `ReservationStatus`, `PaymentStatus`, `ModerationStatus`, `ComplaintStatus`.<br>**1 `trait`:** `EnumOptions` (açılır liste seçenekleri). |
| **Servis Veri Aktarım Nesneleri (`src/Service/Dto/`)** | 13 | `CreateReservationRequest`, `CreateReservationResult`, `ReservationPreview`, `ReservationView`, `SearchCriteria`, `SearchResult`, `SearchResultItem`, `PropertyDetail`, `PropertyInput`, `MonthCalendar`, `Report`, `ReportRow`, `MailMessage` — servisler ile controller/view arasında sıkı tipli sözleşme sağlar. |
| **İstisna Hiyerarşisi (`src/Exception/`)** | 12 | `AppException` taban sınıfı + HTTP eşlemeli alan istisnaları: `ValidationException` (`422`), `ForbiddenException` (`403`), `NotFoundException` (`404`), `ConflictException` / `PriceChangedException` / `InvalidTransitionException` (`409`), `BusyException` / `StorageUnavailableException` / `MailDeliveryException` (`503`), `PersistenceException` (`500`), `UniqueConstraintException` (depo benzersizlik ihlali). |

---

### 1.7 CLI Araçları (`bin/`), Örnek Veri (`src/Seed/`) ve Destek (`src/Support/`)

| Dosya | İşlev |
| --- | --- |
| `bin/seed.php` & `src/Seed/DemoSeeder.php` | Başlangıç örnek verisini üretir (15 kullanıcı, 8 ilan, 16 birim, 6 oda tipi, 54 rezervasyon, 43 yorum, 0 görsel dosya). |
| `bin/gorev.php` | Dakikada bir çalışacak zamanlanmış görev: süresi dolan bekletmeleri kapatır, çıkış tarihi geçenleri tamamlar, günlük yedek alır. |
| `bin/yedek.php` | `BackupService` üzerinden manuel yedek alma, listeleme ve SHA-256 doğrulamalı geri yükleme (`NFR-09`). |
| `bin/kural-boz.php` | 7 çekirdek kuralı geçici olarak bozup ilgili testlerin kırıldığını doğrulayan mutasyon aracı (`docs/kural-bozma-deneyi.md`). |
| `bin/izlenebilirlik.php` | SRS kodları + `#[Group(...)]` + JUnit + Clover kapsam çıktılarından `docs/izlenebilirlik.md` tablosunu üreten araç. |
| `bin/eposta-dene.php` | İsteğe bağlı SMTP bağlantısını ileti göndermeden doğrulayan (`SmtpMailer::probe`) araç. |
| `bin/migrate.php` *(Aşama 3 hazırlığı)* | Çalışma deposunda Aşama 3 MySQL migration'ları için hazırlanmıştır; Aşama 2 JSON ekip teslim paketine dahil değildir. |
| `src/Support/{ClockInterface,SystemClock,FrozenClock}.php` | Zaman soyutlaması: sunucuda `Europe/Istanbul` gerçek saat (`SystemClock`), testlerde sabit/ilerletilebilir saat (`FrozenClock`). |
| `src/Support/{DateRange,Dates,Decimal,Money,Paginator,Logger,Settings,Text,Row}.php` | Tarih aralığı, kuruş tam sayı matematiği, sayfalama, kişisel verisiz günlükleme, merkezi ayarlar (`config/app.php`). |

---

### 1.8 Plan–Uygulama Kapsam Şeffaflığı (İzlenebilirlik, Aşama 3 ve Elle Doğrulama)

| Kapsam Grubu | Durum | Açıklama |
| --- | --- | --- |
| **Otomatik Testle Doğrulanan SRS Maddeleri (`docs/izlenebilirlik.md`)** | **FR 46/46 (%100)**, **BR 30/30 (%100)**, **UC 5/5 (%100)**, **CS 12/12 (%100)**, **T 15/15 (%100)**, **NFR 18/19 (%95)**, **AC 31/32 (%97)** | Ayrıca `docs/tasarim.md` (s. 760) içinde not edilen *"17 FR hiçbir UC'ye bağlı değil"* izlenebilirlik açığı, Bölüm 2.2'deki genişletilmiş `UC-06..UC-11` eşlemesiyle eşlemesiyle izlenmektedir (bkz. not). |
| **Elle Doğrulamaya Bırakılan Maddeler (2 kod)** | `NFR-07`, `AC-10` | Chrome, Firefox, Edge, Safari (son 2 ana sürüm) ve mobil tarayıcılarda görsel/etkileşimli uyumluluk testi PHPUnit ile değil elle tarayıcı kontrolüyle doğrulanır. |
| **Aşama 3'e (Veritabanı Aşaması) Bırakılanlar** | `src/Repository/MySql/` (22 sınıf), `database/migrations/`, `bin/migrate.php`, `tests/Integration/MySqlStorageTest.php` (7 test) | Aşama 2 "veritabanısız JSON prototip" kuralı gereği varsayılan depo JSON'dur (`MySqlStorageTest` JSON modunda bilinçli olarak `Skipped: 7` döner). Bu katman çalışma deposunda MySQL 8.4 ile doğrulandı; ekip deposuna final aşamasında eklenecektir. |
| **SRS Bölüm 11.2 Kapsam Dışı Öğeler** | Plan gereği uygulama dışı | Gerçek ödeme POS / otomatik iade, canlı sohbet, çoklu dil / para birimi, yapay zekâ destekli talep bazlı fiyatlandırma, harici harita / OTA senkronizasyonu, grup/sepet rezervasyonu ve ders kuralı gereği statik resim/ikon çizimleri. |

> **Not:** Yukarıdaki tablo Aşama 2 teslim anının anlık görüntüsüdür. Güncel durum (FR 47/47, NFR 20/21, UC 5/11 otomatik testle; UC-06–UC-11 SRS 9.6–9.11 senaryolarıyla izlenmekte, otomatik testi yoktur) `docs/izlenebilirlik.md` ve `docs/test-raporu.md` dosyalarındadır.

---

## 2. Kullanıcı Hikâyeleri (US) ve Kullanım Senaryoları (Use Case) → Kod Eşlemesi

Aşama 1 SRS Bölüm 2.2'deki 4 kullanıcı hikâyesi (`US-01..US-04`), Bölüm 9'daki 5 temel kullanım senaryosu (`UC-01..UC-05`) ve Tasarım Belgesi Bölüm 7'deki genişletilmiş senaryoların (`UC-06..UC-11`) uçtan uca uygulama karşılıkları aşağıdadır:

### 2.1 Kullanıcı Hikâyeleri (US-01 – US-04)

| Hikâye | Özet Amaç | Bağlı Gereksinimler | Doğrulayan Testler (`docs/izlenebilirlik.md`) |
| --- | --- | --- | --- |
| **US-01** Konaklama Arama | Şehir, tarih, kişi ve türe göre müsait ilan bulma | FR-06..FR-10, UC-01, AC-02, AC-20 | 14 test metodu (`BookingConflictServiceTest`, `ManagementFeaturesTest`, `ReservationFlowTest::testT08...`, `WebTest`, `PhotoServiceTest`, `DemoSeederTest`) |
| **US-02** Rezervasyon Oluşturma ve Çakışma Önleme (Çekirdek) | Müsaitlik + kapasite kontrolü, gecelik döküm ve eşzamanlılıkta çift rezervasyon engeli | FR-11..FR-16, FR-18, FR-33..FR-37, FR-44, UC-02, AC-03..05, 08, 11..15, 17, 19, 21..25 | 64 test metodu (`BookingConflictServiceTest`, `PricingServiceTest`, `DateRangeTest`, `JsonDatabaseTest`, `ReservationRepositoryContractTest`, `ReservationFlowTest`, `ReservationServiceRulesTest`, `ParallelReservationTest`, `WebTest`) |
| **US-03** İlan, Fiyat ve Takvim Yönetimi | İlan/oda oluşturma, fiyat kuralları, takvim kapatma ve talepleri yönetme | FR-20..FR-23, FR-38, FR-42, FR-43, FR-46, UC-03, UC-05, AC-07, 18, 29, 31, 32 | 28 test metodu (`ManagementFeaturesTest`, `PhotoServiceTest`, `PriceRuleServiceTest`, `PricingServiceTest`, `ReservationFlowTest::testT09...`, `WebTest`) |
| **US-04** İptal, İade ve Tarihlerin Serbest Kalması (Çekirdek) | İptal politikasına göre iade önizleme, iptal ve gecelerin anında açılması | FR-17, FR-34, FR-39, FR-40, FR-45, UC-04, AC-06, 09, 16, 26..28 | 23 test metodu (`RefundServiceTest`, `ReservationFlowTest::testT02...`, `ParallelReservationTest::testCs07...`, `BookingConflictServiceTest`, `WebTest`) |

### 2.2 Kullanım Senaryoları (UC-01 – UC-11) Uçtan Uca Zinciri

| Use Case | Aktör | Rota → Controller::Fonksiyon | Service::Fonksiyon → Repository::Fonksiyon | Arayüz (`views/`) | Doğrulayan Başlıca Testler |
| --- | --- | --- | --- | --- | --- |
| **UC-01** Konaklama Arama | Ziyaretçi / Müşteri | `GET /ara` → `PropertyController::search()`<br>`GET /parca/arama` → `searchFragment()`<br>`GET /ilan/{id}` → `show()`<br>`GET /parca/takvim` → `calendarFragment()` | `PropertyService::search()` → `AvailabilityService::availableUnits()` → `BookingConflictService::isAvailable()` → `PricingService::quote()` → `JsonReservationRepository::findOverlapping()` | `property/search.php`, `property/_results.php`, `property/show.php`, `property/_calendar.php` | `ReservationFlowTest::testT08SearchAndReservationUseTheSameRule`, `ManagementFeaturesTest::testSearchFiltersByTypeRoomAmenityAndPriceAndSorts`, `WebTest::testSearchListsAvailablePropertiesAndValidatesDates` |
| **UC-02** Rezervasyon Oluşturma *(ÇEKİRDEK)* | Kayıtlı Müşteri | `GET /api/musaitlik` → `ApiController::availability()`<br>`GET /rezervasyon/onizleme` → `ReservationController::preview()`<br>`POST /rezervasyon` → `store()`<br>`POST /rezervasyon/{no}/odeme` → `pay()` | `ReservationService::preview()` → `create()` (`lockUnit` → `findByIdempotencyKey` → `BookingConflictService::validate()` & `assertAvailable()` → `PricingService::quote()` → `JsonReservationRepository::createWithNights()`) → `pay()` (`PaymentService::simulate()`, `ReservationStateMachine::transition()`) | `reservation/preview.php`, `reservation/show.php`, `reservation/_status.php` | `ReservationFlowTest` (`testCreateStoresPendingHold...`, `testConflictIsRejected...`, `testT03...`, `testT04...`, `testT07...`, `testCs04...`, `testCs09...`), `ParallelReservationTest` (`testT05...`, `testT06...`), `PricingServiceTest` |
| **UC-03** İlan, Fiyat ve Takvim Yönetimi | İlan Sahibi | `/panel/ilan/yeni`, `/panel/ilan/{id}` → `HostController::storeProperty()`, `updateProperty()`, `saveUnit()`, `savePricing()`, `savePhoto()`, `saveCalendar()` | `PropertyService::create()`, `update()`, `saveUnit()`<br>`PriceRuleService::addSeasonRule()`, `setWeekendRule()`, `addLongStayRule()`, `addPricingRule()`<br>`PhotoService::upload()`, `move()`, `delete()`<br>`AvailabilityService::setCalendarRange()` | `host/properties.php`, `host/property_form.php`, `host/units.php`, `host/pricing.php`, `host/photos.php`, `host/calendar.php` | `ManagementFeaturesTest::testHostCreatesProperty...`, `testHostCanEditAndDeleteOnlyOwnProperty`, `PriceRuleServiceTest`, `PhotoServiceTest`, `ReservationFlowTest::testT09HostCannotCloseReservedNights` |
| **UC-04** İptal, İade ve Tarihlerin Serbest Kalması *(ÇEKİRDEK)* | Müşteri / Yönetici | `GET /rezervasyon/{no}/iptal` → `ReservationController::cancelForm()`<br>`POST /rezervasyon/{no}/iptal` → `cancel()` | `ReservationService::cancellationQuote()` → `RefundService::quoteCustomerCancellation()` → `cancelByCustomer()` → `ReservationStateMachine::transition()` (`updateStatusIf` + `releaseNights`) → `PaymentService::refund()` | `reservation/cancel.php`, `reservation/show.php` | `RefundServiceTest` (12 veri seti), `ReservationFlowTest::testT02CancelReleasesNights...`, `testCancellationOnCheckInDayIsRejected`, `ParallelReservationTest::testCs07...` |
| **UC-05** Talebin Onaylanması / Reddedilmesi | İlan Sahibi | `GET /panel/rezervasyonlar`, `GET /parca/panel-rezervasyonlar` → `HostController::reservations()`, `reservationsFragment()`<br>`POST .../onayla` → `approve()`, `POST .../reddet` → `reject()` | `ReservationService::approve()`, `reject()` → `ReservationStateMachine::transition()` → `PaymentService::refund()` (rette `%100` iade) → `NotificationService::notify()` | `host/reservations.php`, `host/_reservations_table.php`, `reservation/show.php` | `ReservationFlowTest::testHostApproveAndRejectWithFullRefund`, `testCs10HostCannotApproveAfter24Hours`, `ReservationServiceRulesTest::testHostApprovalRules`, `testHostRejectionRules` |
| **UC-06** Üyelik, Giriş, Çıkış & Parola Sıfırlama | Ziyaretçi / Herkes | `/giris`, `/kayit`, `/cikis`, `/parola-sifirla`, `/parola-sifirla/{token}`, `/posta-kutusu` → `AuthController`, `MailboxController` | `AuthService::register()`, `login()`, `requestPasswordReset()`, `usableResetToken()`, `resetPassword()` | `auth/login.php`, `auth/forgot.php`, `auth/reset.php`, `mail/index.php`, `mail/show.php` | `AuthServiceTest`, `PasswordResetWebTest`, `FileMailerTest`, `FileMailboxTest`, `SmtpMailerTest`, `WebTest` |
| **UC-07** Rezervasyon Listesi, Profil, Favori & Bildirim | Kayıtlı Müşteri | `/rezervasyonlarim`, `/profil`, `/profil/parola`, `/favoriler`, `/favori/{id}`, `/bildirimler`, `/parca/bildirim-sayaci` → `ReservationController`, `ProfileController` | `ReservationService::listForCustomer()`, `UserService::updateProfile()`, `AuthService::changePassword()`, `FavoriteService::toggle()`, `NotificationService::listForUser()`, `unreadCount()` | `reservation/index.php`, `profile/edit.php`, `profile/favorites.php`, `profile/notifications.php`, `partials/favorite_button.php`, `partials/notification_badge.php` | `ManagementFeaturesTest`, `ReservationServiceRulesTest::testCustomerListSeparates...`, `WebTest::testFavoriteIsToggledWithoutPageReload` |
| **UC-08** Yorum ve Şikâyet | Kayıtlı Müşteri | `/rezervasyon/{no}/yorum` → `ReviewController::create()`, `store()`<br>`/sikayet`, `/sikayetlerim` → `ComplaintController::create()`, `store()`, `index()` | `ReviewService::create()`, `ComplaintService::create()`, `forSender()` | `review/create.php`, `complaint/create.php`, `complaint/index.php` | `ReservationFlowTest::testReviewOnlyForCompletedStayAndOnlyOnce`, `ComplaintFlowTest` |
| **UC-09** Yönetici Denetimi | Yönetici | `/yonetim`, `/yonetim/kullanicilar`, `/parca/kullanicilar`, `/yonetim/ilanlar`, `/yonetim/sikayetler`, `/yonetim/yorumlar`, `/yonetim/denetim` → `AdminController` | `UserService::setStatus()`, `PropertyService::removeByAdmin()`, `ComplaintService::update()`, `ReviewService::moderate()`, `AuditService::paginate()`, `ConsistencyAuditService::violations()` | `admin/dashboard.php`, `admin/users.php`, `admin/_users_table.php`, `admin/properties.php`, `admin/complaints.php`, `admin/reviews.php`, `admin/audit.php` | `ManagementFeaturesTest`, `ReservationFlowTest::testCs11...`, `ComplaintFlowTest::testAdminFormErrors...`, `WebTest` |
| **UC-10** Doluluk & Gelir Raporu (+ CSV) | İlan Sahibi / Yönetici | `/panel/rapor` → `HostController::report()`<br>`/yonetim/rapor` → `AdminController::report()` | `ReportService::build()`, `toCsvRows()` → `JsonReservationRepository::reportRows()` | `reports/report.php` | `ReportServiceTest`, `WebTest::testAdminCanExportReportAsCsv` |
| **UC-11** Otomatik Durum Geçişi & Günlük Yedek | Sistem (`bin/gorev.php`) / Yönetici | `php bin/gorev.php` veya `POST /yonetim/gorev` → `AdminController::runTask()` | `ScheduledTaskService::run()` → `ReservationService::expireHolds()`, `completeStays()`, `BackupService::createDailyIfMissing()` | `admin/dashboard.php` | `ReservationFlowTest::testFr40ScheduledTaskCompletesStaysAndExpiresHolds`, `BackupServiceTest` |

---

## 3. Planlanan ve Uygulanan Arayüzler (Sayfa Haritası, Görünümler ve Kısmi Yenileme)

Aşama 1'de `docs/tasarim.md` Bölüm 8'de planlanan 6 ekran taslağı ve rol bazlı sayfa haritası, Bootstrap 5.3.3 ve özel CSS temasıyla (**toplam 48 görünüm dosyası**) gerçekleştirilmiştir. Ders kuralı gereği statik resim/ikon/çizim dosyası hazırlanmamış; takvim CSS Grid ile, görsel yer tutucular ise türe göre renkli emoji kutularıyla üretilmiştir.

### 3.1 Aşama 1 Taslakları → Uygulama Karşılığı ve Yerel Statik Dosyalar

| Taslak (`docs/tasarim.md` 8.1) | Uygulamadaki Adres | Görünüm Dosyası | Statik Varlıklar (Tamamen İnternetsiz / Offline) |
| --- | --- | --- | --- |
| `01-ana-sayfa.png` | `GET /` | `views/home/index.php` | `public/assets/bootstrap.min.css` (yerel Bootstrap 5.3.3 CSS) |
| `02-arama-sonuclari.png` | `GET /ara` | `views/property/search.php` + `_results.php` | `public/assets/bootstrap.bundle.min.js` (yerel Bootstrap 5.3.3 JS) |
| `03-ilan-detay-rezervasyon.png` | `GET /ilan/{id}` | `views/property/show.php` + `_calendar.php` | `public/assets/app.css` (modern tema, WCAG AA kontrast, odak çerçevesi, CSS Grid takvim) |
| `04-rezervasyon-ozeti.png` | `GET /rezervasyon/onizleme` | `views/reservation/preview.php` | *(Harici CDN ve Google Fonts bağlantısı yoktur; sıfır internetle çalışır.)* |
| `05-giris-kayit.png` | `GET /giris` | `views/auth/login.php` | |
| `06-ilan-sahibi-paneli.png` | `GET /panel/takvim` | `views/host/calendar.php` | |

### 3.2 Tüm Arayüz Dosyaları (`views/` — 48 Dosya)

| Grup / Rol | Görünüm Dosyaları | Açıklama |
| --- | --- | --- |
| **Ortak Yerleşim & Hata (10 dosya)** | `views/layout.php`, `views/errors/error.php`, `views/errors/fragment.php`, `views/partials/{admin_nav,host_nav,favorite_button,notification_badge,pagination,photo,property_card}.php` | Üst/alt menü, 60 dk canlı oturum sayacı (`#oturum-sayaci`), `bolumIstegi`/`jsonIstegi`/`bolumUyarisi` hata yardımcıları, favori `fetch` düğmesi, sayfalama, emoji yer tutucular. |
| **Herkese Açık / Ziyaretçi (10 dosya)** | `views/home/index.php`, `views/property/{search,_results,show,_calendar}.php`, `views/auth/{login,forgot,reset}.php`, `views/mail/{index,show}.php` | Arama çubuğu, filtreleme & canlı arama, aylık takvim, JSON fiyat/müsaitlik önizleme, giriş/kayıt, parola sıfırlama ve yerel geliştirme posta kutusu. |
| **Kayıtlı Müşteri (11 dosya)** | `views/reservation/{preview,index,show,_status,cancel}.php`, `views/profile/{edit,favorites,notifications}.php`, `views/review/create.php`, `views/complaint/{create,index}.php` | Gecelik dökümlü onay, simüle ödeme, canlı durum bölümü, iade önizlemeli iptal, profil/şifre değiştirme, favoriler, bildirimler, yorum ve şikâyet takibi. |
| **İlan Sahibi (10 dosya)** | `views/host/{dashboard,properties,property_form,units,pricing,photos,calendar,reservations,_reservations_table}.php`, `views/reports/report.php` | Özet KPI'lar, ilan/oda CRUD, 4 alt formlu fiyat kuralları, güvenli fotoğraf yükleme/sıralama, kilitli takvim, gelen talepler ve doluluk/gelir raporu (+ CSV). |
| **Yönetici (7 dosya)** | `views/admin/{dashboard,users,_users_table,properties,complaints,reviews,audit}.php` (+ ortak `views/reports/report.php`) | Sistem özeti, zamanlanmış görev çalıştırma, canlı aramalı kullanıcı kısıtlama, ilan kaldırma, şikâyet yanıtlama, yorum gizleme ve denetim günlüğü. |

### 3.3 Kısmi Yenileme ve AJAX Uç Noktaları (Ders Kalıbı + Ödev Bölüm 5)

| Sayfa Bölümü | Uç Nokta | Yöntem / Biçim | Arka Plan Güvenlik Önlemleri |
| --- | --- | --- | --- |
| İlan aylık müsaitlik takvimi | `GET /parca/takvim` | HTML parça · `setInterval(..., 5000)` | `session_write_close()`, yayında olmayan ilana 404, oturum süresini uzatmaz |
| İlan sahibi gelen rezervasyonlar | `GET /parca/panel-rezervasyonlar` | HTML parça · `setInterval(..., 5000)` | `session_write_close()`, `$host` rol yetkisi (403/401), yalnız kendi ilanları |
| Üst menü okunmamış bildirim sayacı | `GET /parca/bildirim-sayaci` | HTML parça · `setInterval(..., 5000)` | `session_write_close()`, `auth` yetkisi, zaman aşımında `401` → `/giris` |
| Rezervasyon durumu & kalan bekletme | `GET /api/rezervasyon/{no}/durum` | JSON · `setInterval(..., 5000)` | `session_write_close()`, `viewFor` sahiplik kontrolü (403), sunucu zamanı, hata uyarısı |
| İlan fiyat ve müsaitlik önizleme | `GET /api/musaitlik` | JSON · kullanıcı tıklaması | `session_write_close()`, `BookingConflictService` + `PricingService` tek kaynak |
| Canlı arama (ilanlar ve kullanıcılar) | `GET /parca/arama`, `GET /parca/kullanicilar` | HTML parça · 300 ms debounce | `session_write_close()`, yetki kontrolü, formların `donus` adresi gerçek sayfa yolu |
| Favori ekle / çıkar (Bonus) | `POST /favori/{id}` | HTML parça (`fetch`) + CSRF | CSRF doğrulaması, JS kapalıysa normal PRG yönlendirmesi (`returnPath`) |
| 60 dk canlı oturum sayacı (Bonus) | `GET/POST /api/oturum` | JSON | `GET` süreyi uzatmaz; `POST` (tıklama) CSRF ile süreyi 3600 sn'ye yeniler |

---

## 4. Yapılan Analizler, Yöntemler ve Somut Sonuçlar

Proje boyunca aşağıdaki **10 teknik analiz ve denetim** yürütülmüş, her birinin somut çıktıları kaydedilip eksikler giderilmiştir:

| # | Yapılan Analiz | Araç / Yöntem | Somut Sonuç |
| :---: | --- | --- | --- |
| **1** | **Statik Kod Analizi** | `php vendor/bin/phpstan analyse --memory-limit=1G` (Seviye 6: `src`, `tests`, `bin`, `config`, `public/index.php`) | **261 / 261 dosya — `[OK] No errors` (0 hata).** Tip güvenliği, null denetimleri ve ölü kodlar doğrulandı. |
| **2** | **Kod Biçimi (PSR-12) Analizi** | `php vendor/bin/phpcs` (`phpcs.xml`) | **261 / 261 dosya — 0 hata, 0 uyarı.** Tüm PHP sınıfları PSR-12 standardına tam uyumludur. |
| **3** | **Mimari Katman ve Framework Yasağı Analizi** | `Tests\Unit\ArchitectureTest` (Reflection + kaynak tarama) | **6 / 6 test geçti.** Controller → Repository atlaması 0, View → Service/DB/PDO çağrısı 0, Service → somut Json/MySql bağımlılığı 0, harici framework 0. |
| **4** | **Çekirdek Servis Satır Kapsamı Analizi (NFR-16)** | PHPUnit + Xdebug Clover (`composer izlenebilirlik`, hedef `≥ %90`) | `BookingConflictService`: **%96,4** (106/110)<br>`ReservationService`: **%99,7** (348/349)<br>`AvailabilityService`: **%98,4** (63/64)<br>`PricingService`: **%96,8** (30/31) — 4/4 servis hedefin üstünde. |
| **5** | **Kural Bozma / Mutasyon Analizi** | `php bin/kural-boz.php` (`docs/kural-bozma-deneyi.md`) | **7 / 7 deney başarılı.** Yarı açık aralık (2 test), süresi dolan bekletme (7 test), hafta sonu (5 test), uzun konaklama eşiği (1 test), iade eşiği (1 test), koşullu güncelleme (1 test) ve gece benzersizliği (3 test) bozulduğunda ilgili testler anında kırıldı; dosya geri yüklenince **249 / 249** hızlı test *(255 toplam testten 6 eşzamanlılık testi hariç)* yeniden geçti. |
| **6** | **Güvenlik, IDOR ve Otomatik Form/Sayfa Taraması (13.11)** | Geçici veri klasöründe 4 rolle (ziyaretçi, müşteri, ilan sahibi, yönetici) otomatik istek & yetki taraması | **7.332 sayfa isteği + 1.351 form gönderimi + 23 yetki (IDOR) denemesi** yapıldı. Yetkisiz değiştirme denemelerinin **23 / 23'ü `403`** ile engellendi. Bulunan 6 hata (**H-05 – H-10**) düzeltildi ve testleri eklendi; tekrar taramada 0 hata. |
| **7** | **Erişilebilirlik (WCAG 2.1 AA — NFR-12) & Mobil Analiz** | 26 sayfada tarayıcı kontrast ölçümü + 375 px mobil taşma kontrolü + DOM/XPath testleri (`WebTest`) | Metin kontrastları **4,6:1 – 7,7:1** (≥ 4,5:1), form kenar kontrastı **1,6:1 → 3,2:1** (WCAG 1.4.11), klavye odağı **2 px**, 0 etiketsiz form alanı, 0 `onchange` otomatik gönderimi, 375 px mobilde 0 yatay taşma. |
| **8** | **Eşzamanlılık ve Performans Analizi (T-05, T-06, T-10, NFR-01)** | `ParallelReservationTest` (`proc_open` ile 50 gerçek paralel PHP süreci) | **T-05:** 50 paralel istekte tam **1 `OK`, 49 `CONFLICT`**, 3 gece, 0 ihlal.<br>**T-05b:** Uygulama kontrolü kapalıyken yalnızca `UNIQUE` kısıtıyla **1 `OK`, 49 `UNIQUE`**.<br>**NFR-01:** 50 paralel aramada p95 = **597 ms** (hedef < 3000 ms).<br>**T-10:** 2 paralel yazıcı × 40 kayıt = 80 benzersiz satır, 0 bozulma. |
| **9** | **Veri Tutarlılığı Analizi (T-11)** | `ConsistencyAuditService::violations()` (DemoSeeder + her `ReservationFlowTest::tearDown()`) | Sağlıklı veride **0 ihlal**; kasıtlı enjekte edilen çifte rezervasyon/hayalet kayıt denetim sorgusuyla yakalandı (`LoggingAndAuditTest`). |
| **10** | **Aşama 2 Ödev + Dönem Projesi Şartları Son Denetimi (16–19.11)** | Kod, görünüm, `paylasim/` paketleri ve ağ bağımlılığı denetimi | 6 formda `$old`/hata koruma eksikleri, 2 görünümde saat soyutlaması (`ClockInterface`), canlı arama `donus` adresi düzeltmeleri ve Bootstrap 5.3.3'ün yerel/internetsiz hâle getirilmesi tamamlandı; **255 test / 1.896 doğrulama** (JSON'da 248 aktif, 7 MySQL Aşama 3 testi atlanır) 0 hatayla geçti. |

---

## 5. Test Haritası: Hangi Test Dosyası Neyi Test Ediyor?

Projede **29 test sınıfı** (203 test metodu; `#[DataProvider]` veri setleriyle toplam **255 test** — JSON modunda **248 aktif**, Aşama 3'e ait `MySqlStorageTest` içindeki **7 test** bilinçli olarak `Skipped` durumundadır) yer almaktadır.

### 5.1 Test Altyapısı ve Yardımcı Sınıflar (`tests/Support/` ve `tests/bin/`)

| Dosya | Rolü |
| --- | --- |
| `tests/Support/InMemory/InMemoryServices.php` & `InMemory*Repository.php` (9 dosya) | `BookingConflictServiceTest` ve `PricingServiceTest` için diske hiç dokunmayan bellekte çalışan sahte Repository katmanı (`MemoryTable`) + `FrozenClock`. |
| `tests/Support/AppTestCase.php` & `TestSettings.php` | Entegrasyon ve eşzamanlılık testlerinin taban sınıfı: her test için `sys_get_temp_dir()` altında geçici klasör ve `FrozenClock('2026-11-01 10:00:00')` kurar; `storage/data` dosyalarına dokunmaz. |
| `tests/bin/rezervasyon-isci.php` | `ParallelReservationTest` tarafından 50 ayrı işletim sistemi süreci olarak başlatılan paralel işçi betiği. |
| `tests/bin/sahte-smtp.php` | `SmtpMailerTest` için yerel TCP portunda çalışan sahte SMTP sunucusu. |

### 5.2 Birim Testleri (`tests/Unit/` — 13 Test Sınıfı, 113 Test)

| Test Dosyası | Test Sayısı | Hangi Kuralı / Sınıfı Neyi Test Ediyor? |
| --- | :---: | --- |
| `tests/Unit/Service/BookingConflictServiceTest.php` | 10 | **InMemory sahte depo + `FrozenClock`:** Tarih kuralları (`BR-01, 02, 14`), kapasite/pasif/kendi ilanı engeli (`BR-03, 19`), **sınır:** çıkış günü yeni girişe açık (`10–12` doluyken `12–14` ve `08–10` serbest, `11–13` çakışır), **sınır:** `expires_at ± 1 sn` tembel süre dolumu (`FR-34`), kapalı geceler & birim izolasyonu (`BR-04, 22`), 3 alternatif öneri (`FR-36`), **H-01** yalnızca dolu gecelerin listelenmesi, takvim durumları, iptal/ret kayıtlarının engellememesi. |
| `tests/Unit/Service/PricingServiceTest.php` | 8 | **InMemory sahte depo:** `AC-23` Temmuz sezonu (`+%30`) + Cuma/Cumartesi hafta sonu (`+%20`) gecelik dökümü (`1.560 + 1.560 + 1.300 = 4.420,00 TL` konaklama + `%10` KDV = `4.862,00 TL` toplam), `AC-24` 7 gecede `%10` indirim + KDV (`9.523,80 TL`), tekil kurallar, sezon başlangıç/bitiş sınır geceleri, takvim istisnasının çarpanları ezmesi (`AC-25`), sezon önceliği (`BR-26`), **sınır:** 6/7/28 gece indirim eşikleri (`BR-24`), `333,33 TL` gece bazlı yarıdan yukarı yuvarlama ve döküm toplam eşitliği (`T-13, BR-25`). |
| `tests/Unit/Service/RefundServiceTest.php` | 12 | **`#[DataProvider('thresholds')]`:** Katı 14 gün `%50` / 13 gün `%0`, Orta 5 gün `%100` / 4 gün `%50` / 1 gün `%50`, Esnek ≥1 gün `%100`; SRS örnek tutarları; giriş günü & son durumlarda iptal reddi (`BR-18`); ödemesiz iptal (`0/0`); rezervasyon anındaki politika anlık görüntüsü (`BR-29, AC-28`); ret/yönetici iptali/süre dolumunda `%100` iade (`BR-28`). |
| `tests/Unit/Service/ReservationStateTest.php` | 38 | **`#[DataProvider('allPairs')]`:** 6×6 = 36 durum geçiş çiftinin izin tablosu (`T-02, FR-15`), yalnızca `Beklemede` ve `Onaylandi` durumlarının gece tutması (`BR-12`), son durumlardan çıkış olmaması. |
| `tests/Unit/Repository/JsonDatabaseTest.php` | 6 | `UNIQUE(unit_id, night_date)` kısıtı (`FR-18`), `transaction()` içinde hatada tam geri alma (`.json` yazılmaz, `FR-33`), koşullu `update()` etkilenen satır sayısı (`1` vs `0`), otomatik artan `id`, `.tmp` + `.journal.json` yarım yazma kurtarma (`CS-12`), bozuk JSON dosyasında `PersistenceException` (`NFR-10`). |
| `tests/Unit/Support/DateRangeTest.php` | 12 | **`#[DataProvider('srsExampleTable')]`:** SRS 4.2'deki 8 çakışma aralığı (`T-01, AC-11`), yarı açık geceler (`BR-02, 11, 13`), rapor dönem kesişimi (`BR-30`), `2026-02-30` geçersiz tarih reddi (`BR-01`), alternatif için `shift()` (`FR-36`). |
| `tests/Unit/Support/MoneyTest.php` | 5 | Kuruş `int` aritmetiği, yarıdan yukarı yuvarlama (`roundDiv`), çoklu çarpanlarda tek yuvarlama (`applyFactors`), yüzde hesabı, `Decimal` dönüşümü ve geçersiz ondalık reddi (`BR-25`). |
| `tests/Unit/Support/SettingsTest.php` | 4 | `config/app.php` sayısal sabitlerinin SRS ile birebir uyumu (`10 dk`, `24 sa`, `30 gece`, `365 gün`, `5 sn`, `5 deneme / 15 dk`, `60 dk`, `2 MB`, `3 alt`), `Europe/Istanbul` saat dilimi (`NFR-17`), varsayılan JSON depo ve simüle e-posta. |
| `tests/Unit/ArchitectureTest.php` | 6 | Katman kuralları (`NFR-08, NFR-11`): Controller → Repository yasağı, View → Service/DB/PDO yasağı, Service → somut `Json`/`MySql` yasağı, tek PDO katmanı MySQL, her Repository arayüzünün uygulaması, framework yasağı (`composer.json`). |
| `tests/Unit/Core/KernelTest.php` | 2 | `Kernel::warningToException` (`H-05, NFR-10`): PHP uyarılarının istisnaya çevrilmesi, `@` ile susturulan uyarıların ve deprecation bildirimlerinin bırakılması. |
| `tests/Unit/Service/Mail/FileMailboxTest.php` | 2 | Simüle posta kutusunda en yeni iletinin başta listelenmesi ve `..`, `../data/users` gibi yol geçişlerinin reddi (`FR-04`). |
| `tests/Unit/Service/Mail/FileMailerTest.php` | 2 | E-posta konu satırında `\nBcc:` başlık enjeksiyonu temizliği ve klasör yazılamazken `MailDeliveryException` fırlatılması (`FR-04`). |
| `tests/Unit/Service/Mail/SmtpMailerTest.php` | 6 | Sahte TCP SMTP sunucusuyla `EHLO → AUTH PLAIN → MAIL FROM → RCPT TO → DATA → QUIT`, UTF-8 kodlama, hatalı girişte parola sızdırmama, `STARTTLS` zorunluluğu, `probe()`, erişilemeyen sunucu ve CRLF enjeksiyonu (`FR-04`). |

### 5.3 Entegrasyon Testleri (`tests/Integration/` — 15 Test Sınıfı, 136 Test)

| Test Dosyası | Test Sayısı | Hangi Akışı / Senaryoyu Test Ediyor? |
| --- | :---: | --- |
| `tests/Integration/ReservationRepositoryContractTest.php` | 8 | **`#[DataProvider('depolar')]` (JSON + InMemory Sözleşme Testi):** Aynı 4 test (`testOverlapQueryUsesHalfOpenInterval`, `testOnlyPendingAndConfirmedReservationsAreReturned`, `testConditionalUpdateOnlyChangesTheExpectedStatus`, `testSameNightCannotBeStoredTwice`) hem gerçek `JsonReservationRepository` hem `InMemoryReservationRepository` üzerinde çalıştırılır. |
| `tests/Integration/ReservationFlowTest.php` | 24 | Servis + JSON depo uçtan uca yaşam döngüsü ve her `tearDown()`'da `ConsistencyAuditService` (`T-11`): anında/onaylı bekletme (`10 dk`/`24 sa`), çakışma & 3 alternatif, arka arkaya konaklama, `T-03` tembel süre dolumu, `T-04` idempotency, `T-07` gece yazma hatasında tam rollback, `CS-04` bayat önizleme reddi, fiyat değişiminde `PriceChangedException`, `CS-09` başarısız/tekrar ödeme, `CS-10` 24 sa sonrası onay reddi, `T-02` iptal & geçersiz geçiş reddi, giriş günü iptal reddi, `T-08` arama–rezervasyon tutarlılığı, `T-09` rezervasyonlu gece kapatma reddi, `CS-11` yönetici ilan kaldırma & `%100` iade, `FR-40` zamanlanmış görev, `BR-09` yalnızca tamamlanmış konaklamaya tek yorum, IDOR engeli, işlem dışı `lockUnit` reddi. |
| `tests/Integration/ReservationServiceRulesTest.php` | 10 | Çekirdek servis kenar/ret dalları (`NFR-16`): iletişim & form anahtarı doğrulama, başkasının form anahtarına `403`, çifte ödeme reddi, süresi dolmuş bekletme iptali, ilan sahibi onay/ret kuralları, yönetici kaldırmada geçmiş/gelecek ayrımı, müşteri yaklaşan/geçmiş ayrımı, `createStub` ile tutarsız depoda geçersiz geçişin reddedilip `gecersiz_gecis` olarak denetim kaydına yazılması. |
| `tests/Integration/WebTest.php` | 34 | Ön denetleyici (`Kernel::handle`) uçtan uca HTTP: örnek veri & yerel Bootstrap (CDN yok), **CSRF 419**, misafir yönlendirme (`donus`), POST çıkış, ilan detayı & yorum dağılımı, **WCAG form etiketleri ve `onchange` yasağı (`NFR-12`)**, rol bazlı **403**, **XSS kaçışı**, kısmi takvim & `$clockNow`, arama & tarih hatası, CSV dışa aktarma, **60 dk oturum zaman aşımı**, yoklama isteklerinin oturumu uzatmaması & **401**, `fetch` favori, **canlı arama parçalarında `donus` adresi**, kısa parça hataları, bozuk UTF-8 `400`, JSON `/api/musaitlik` & `/api/rezervasyon/{no}/durum`, **422 ve 303 PRG form değer koruma**, `H-01` dolu geceler, `H-05` dizi query, `H-06` geçersiz ay, `H-08` bilinmeyen seçim, `#oturum-sayaci`. |
| `tests/Integration/PasswordResetWebTest.php` | 6 | Kayıtlı/kayıtsız e-postaya aynı yanıt (hesap gizliliği), yerel `/posta-kutusu` (`Cache-Control: no-store`, dış IP'ye 404), **H-02 / H-03** süresi dolmuş/kullanılmış bağlantıda `410 Gone`, posta yazılamazsa `503` + log, SMTP modunda posta kutusunun kapanması. |
| `tests/Integration/AuthServiceTest.php` | 9 | `password_hash` & düz metin yok, e-posta tekilliği, self-kayıtta `Yonetici` engeli, **5 hatalı girişte 15 dk kilit**, kısıtlı hesap engeli, SHA-256 sıfırlama jetonu (`60 dk`, tek kullanım, **H-02**), şifre değiştirme & açık sıfırlama bağlantılarının iptali (**H-09**). |
| `tests/Integration/ManagementFeaturesTest.php` | 9 | İlan/oda oluşturma, başkasının ilanı IDOR engeli (`403`), arama filtreleri & sıralama, favori ekle/çıkar, yönetici yorum gizleme + `AuditLog`, şikâyet, çift taraflı bildirim, hesap kısıtlama (neden zorunlu), profil güncelleme. |
| `tests/Integration/PriceRuleServiceTest.php` | 2 | **H-07:** Aynı verginin (büyük/küçük harf & boşluk bağımsız) ve aynı kapsamda aynı uzun konaklama eşiğinin ikinci kez eklenmesinin reddi. |
| `tests/Integration/PhotoServiceTest.php` | 7 | Geçerli PNG'nin 32 hex rastgele adla kaydı, `/foto/{id}` sunumu, oda-ilan uyumu, sahte uzantı (`.jpg` içine PNG), PHP betiği enjeksiyonu, `> 2 MB` reddi, başkasının ilanı `ForbiddenException` (`FR-46, NFR-19, AC-31`). |
| `tests/Integration/ComplaintFlowTest.php` | 6 | Şikâyetin yönetim kutusuna düşmesi & tüm aktif yöneticilere bildirim, yönetici yanıtının müşteriye ulaşması (`H-04`), ilan/rezervasyon zorunluluğu, web akışı, yönetici form hatası PRG, **H-10** seçilen ilanın rezervasyonla uyuşmaması. |
| `tests/Integration/ReportServiceTest.php` | 2 | **T-15 (`BR-30, AC-30`):** Elle hesaplanan doluluk (`8 / 60 = %13,33`) ve iade düşülmüş net gelir (`10.000 TL`) doğrulaması; ilan sahibi/yönetici ayrımı ve `reportRows` ödemeler birleşimi. |
| `tests/Integration/BackupServiceTest.php` | 5 | Tam yedekleme & geri yükleme + ID sayacı uyumu, son 7 yedeğin saklanması, günlük tek yedek, SHA-256 özeti kurcalanmış yedeğin reddi, `../` yol geçişi engeli (`NFR-09`). |
| `tests/Integration/LoggingAndAuditTest.php` | 5 | Günlüklerde kişisel veri/parola/jeton gizliliği (`NFR-04, NFR-10, NFR-18`), enjekte `500` sunucu hatasının teknik detay sızdırmadan loglanması, **T-11** kasıtlı çifte rezervasyon tespiti, bekletme bitiş saniyesi (`NFR-17`). |
| `tests/Integration/DemoSeederTest.php` | 2 | Her ilanda tamamlanmış konaklamalardan ≥4 yorum + 0 tutarlılık ihlali; ders kuralı gereği 0 görsel dosya + `emoji-foto` yer tutucuları (`AC-29`). |
| `tests/Integration/MySqlStorageTest.php` | 7 | *(Aşama 3 — JSON modunda `Skipped: 7`)* `EVOTEL_TEST_STORAGE=mysql` ile InnoDB migration, `SELECT ... FOR UPDATE`, `UNIQUE(unit_id, night_date)`, `CHECK` kısıtı ve koşullu `UPDATE` testleri. |

### 5.4 Eşzamanlılık Testleri (`tests/Concurrency/` — 1 Test Sınıfı, 6 Test)

| Test Dosyası | Test Metodu | Sınanan Paralel Senaryo (`proc_open` ile gerçek alt süreçler) |
| --- | --- | --- |
| `tests/Concurrency/ParallelReservationTest.php` | `testT05FiftyParallelRequestsCreateExactlyOneReservation` | 50 paralel süreç aynı birim ve aralığa saldırır → tam **1 `OK`**, **49 `CONFLICT`**, 3 gece kaydı, 0 ihlal. |
| `tests/Concurrency/ParallelReservationTest.php` | `testT05bWithAppChecksDisabledTheUniqueConstraintAloneAllowsOnlyOne` | Uygulama kontrolü kapalı (`ham-rezervasyon`) 50 paralel istek → yalnızca `UNIQUE(unit_id, night_date)` kısıtıyla **1 `OK`**, **49 `UNIQUE`**, yarım kayıt yok. |
| `tests/Concurrency/ParallelReservationTest.php` | `testT06PartialOverlapOneWinsBackToBackBothWin` | Kısmen kesişen (`10–12`, `11–13`) iki paralel istekte 1 kazanan; arka arkaya (`20–22`, `22–24`) iki istekte **ikisi de kazanır**. |
| `tests/Concurrency/ParallelReservationTest.php` | `testCs07CancellationRacingWithNewRequestsNeverDoubleBooks` | 1 iptal süreci ile aynı geceleri isteyen 10 yeni rezervasyon süreci yarışır → çift rezervasyon olmaz. |
| `tests/Concurrency/ParallelReservationTest.php` | `testNfr01FiftyConcurrentSearchesStayUnderThreeSecondsAtP95` | 50 paralel arama isteğinin p95 yanıt süresi `< 3000 ms`. |
| `tests/Concurrency/ParallelReservationTest.php` | `testT10ConcurrentWritesDoNotCorruptStorage` | 2 paralel süreç aynı anda 40'ar bildirim yazar → JSON dosyası bozulmaz, 80 benzersiz satır eksiksiz yazılır. |

---

## 6. Yapay Zekâ Kullanımı, Hataları ve Yapılan Düzeltmeler

Projenin Aşama 2 prototipinde kodlama desteği olarak Claude Code (Claude Opus 5.5 / Claude Fable 5) ve görsel tasarım belirteçleri için Lovable kullanılmıştır (tüm günlük kayıtları ve ekip üyesi kod inceleme notları: [ai-gunlugu.md](ai-gunlugu.md)). Üretilen her çıktı kod incelemesi, tarayıcı denemesi, otomatik tarama ve PHPUnit/PHPStan/PHPCS doğrulamasından geçirilmiştir. Yapay zekânın **yanıldığı, ders kuralını ihlal ettiği, eksik bıraktığı veya önerisinin reddedildiği 15 somut vaka** ve yapılan düzeltmeler aşağıdadır:

| # | Tarih | Yapay Zekânın Ürettiği / Önerdiği Hatalı Durum | Nasıl Fark Edildi? | Yapılan Düzeltme ve İlgili Dosya / Test |
| :---: | --- | --- | --- | --- |
| **1** | 08–09.11 | **Ders kuralı ihlali (GD çizim fotoğrafları):** "İlanların resimleri olsun" isteği üzerine örnek veriye PHP GD ile çizilmiş 36 fotoğraf eklendi; ders belgesindeki *"Resim, ikon veya çizim dosyası hazırlanmaz"* kuralıyla çelişiyordu ve yapay zekâ uyarmadı. | 09.11 kural denetiminde ders belgesi yeniden okunurken | `DemoPhotoPainter` ve `demo_photos` kodu depodan tamamen silindi (PR #84, #86); ilanlar emoji yer tutuculara döndürüldü (`DemoSeederTest::testDemoDataShipsNoPicturesAndListingsUseEmojiPlaceholders`). |
| **2** | 08.11 | **Parola sıfırlama e-postasının görünmemesi (H-03):** İlk sürüm e-postayı yalnızca `storage/mail` klasörüne yazıyor, hata olursa yutuyordu; kullanıcı bağlantıyı tarayıcıdan göremiyordu. | Grup üyesi yerel sunucuda elle denerken (Issue #80) | Yerel `/posta-kutusu` (`MailboxController`, `FileMailbox`), isteğe bağlı kütüphanesiz `SmtpMailer` ve `MailDeliveryException → 503` eklendi (PR #81; `PasswordResetWebTest`, `FileMailerTest`, `SmtpMailerTest`). |
| **3** | 08.11 | **Şikâyet akışının yarım kalması (H-04):** Şikâyet kaydediliyor ama yöneticilere bildirim gitmiyor ve müşterinin takip edeceği sayfa bulunmuyordu. | Elle denemede (Issue #82) | Yönetici bildirimi, `GET /sikayetlerim` sayfası ve yönetici yanıtında müşteriye bildirim eklendi (PR #83; `ComplaintFlowTest`). |
| **4** | 10.11 | **Oturum zaman aşımının hiç çalışmaması:** 5 saniyede bir yenilenen `/parca/` bölümleri oturumun son işlem zamanını her seferinde yeniliyordu; oturum hiç kapanmıyordu. | Kod incelemesi + zaman aşımı 1 dk'ya indirilerek tarayıcı denemesi | `Kernel` içinde `/parca/` istekleri kullanıcı işlemi sayılmadı; oturumu biten arka plan isteğine `401` dönüldü (PR #86; `WebTest::testPolledFragmentDoesNotKeepTheSessionAlive`). |
| **5** | 10.11 | **WCAG 2.1 AA erişilebilirlik ihlalleri (NFR-12):** İkincil metin kontrastı `4,47:1` (< 4,5:1), geçmiş takvim günü `2,16:1`, klavye odağı belirsizdi; 4 `<select>` elemanı `onchange` ile formu otomatik gönderiyordu. | 26 sayfada kontrast ölçümü ve klavye testi | Renk paleti düzeltildi, 2 px odak çerçevesi eklendi, `onchange` yerine "Göster/Uygula" düğmeleri kondu (PR #86; `WebTest::testFormFieldsAreLabelled`, `testSelectsDoNotSubmitOnChange`). |
| **6** | 10.11 | **Ekip deposu paket betiğinde dosya silme hatası:** Aktarım betiğinde eski `src/Model/Property.php` dosyasını silen adım, yerine kopyalanan yeni dosyayı da silecekti. | Paket betiği çalıştırılmadan önce kod incelemesinde | Hatalı silme adımı kaldırıldı; 20 commit ekip deposunun temiz bir kopyasına sırayla uygulanarak doğrulandı. |
| **7** | 12.11 | **Aynı zaman aşımı hatasının yeni JSON ucunda tekrarlanması:** Yeni eklenen `GET /api/rezervasyon/{no}/durum` ucu oturumu tekrar uzatıyordu. | Değişiklik gözden geçirilirken | `Kernel::dispatch` içinde `GET /api/` istekleri de işlem dışı bırakıldı (PR #87; `WebTest::testReservationStatusIsServedAsJsonToAllowedUsersOnly`). |
| **8** | 12.11 | **Kural bozma deneyinde 0 test kırılması:** Birim testleri `InMemory` sahte depoya taşınınca `JsonReservationRepository`'nin yarı açık aralık sorgusu ve koşullu güncellemesi hızlı testlerde testsiz kaldı. | `php bin/kural-boz.php` çalıştırıldığında | Hem JSON hem InMemory deposunu aynı testlerle sınayan `ReservationRepositoryContractTest` eklendi; 7/7 kural yakalandı (PR #87). |
| **9** | 12.11 | **Müsait değil yanıtında dolu gecenin gizli kalması (H-01):** Çıkış günü kuralı doğru çalışmasına rağmen hangi gecenin dolu olduğu gösterilmediği için kural bozuk sanıldı. | Elle denemede | `BookingConflictService::unavailableNights()` eklendi; önizleme ve `/api/musaitlik` dolu geceleri çıkış günü hariç listeler (PR #88; `WebTest::testUnavailableAnswerNamesTheTakenNights`). |
| **10** | 12.11 | **Parola sıfırlama bağlantısının 60 dk sonra da formu açması (H-02):** `AuthController::showReset` jetonu açılışta denetlemiyordu; 10.11 denetiminde görülüp ertelenmişti. | Elle denemede | `AuthService::usableResetToken()` hem `GET` hem `POST`'ta çalıştırıldı; geçersiz/süresi dolmuş bağlantıda `410 Gone` dönülür (PR #88; `PasswordResetWebTest::testExpiredOrUsedLinkShowsAMessageInsteadOfTheForm`). |
| **11** | 13.11 | **Otomatik tarama ve kod okumada yakalanan 6 hata (H-05 – H-10):** Dizi query string'de PHP uyarısı ve dosya yolu sızması (`H-05`), takvimde `2026-13` ile 500 (`H-06`), aynı vergi/uzun konaklama eşiğinin iki kez eklenmesi (`H-07`), bilinmeyen seçimin sessizce varsayılana dönüp kapalı geceleri açması (`H-08`), parola değişiminde eski sıfırlama bağlantısının açık kalması (`H-09`), şikâyette ilan-rezervasyon uyumsuzluğu (`H-10`). | 8.683 otomatik istek taraması ve kod okuma | `Kernel::warningToException`, `display_errors=0`, `View::selected`, `HostController`, `PriceRuleService`, `AuthService::changePassword`, `ComplaintService::create` düzeltildi; 9 yeni test eklendi (PR #89). |
| **12** | 14.11 | **Lovable'ın React/Tailwind kodu ve yarıda kalması:** Lovable yeniden tasarımı yarıda kesti ve ders kuralına aykırı React/Tailwind üretti; ayrıca form kenar kontrastı `1,6:1` kaldı. | Çıktı incelenirken ve kontrast ölçümünde | React/Tailwind kodu tamamen reddedildi; yalnızca tasarım belirteçleri alınıp PHP + Bootstrap ile uygulandı; form kenar kontrastı `3,2:1` yapıldı (PR #91). |
| **13** | 16.11 | **Formlarda eksik kalan `$old` değer koruma ve görünümlerde doğrudan saat çağrısı:** `views/host/pricing.php` içinde `$old` kullanılmamış, `photos.php`/`preview.php`/`report.php`/yönetim formlarında bazı seçimler sıfırlanmış; `_calendar.php` ve `_reservations_table.php` `FrozenClock` yerine sistem saatini çağırıyordu. | Aşama 2 Bölüm 1–8 görünüm görünüm son denetiminde | 6 formda değer ve alan hatası korunması tamamlandı; `Kernel` üzerinden `$clockNow` paylaşıldı (`WebTest::testFormErrorsKeepTheValuesTheUserTyped`, `testCalendarFragmentIsPartialHtml`). |
| **14** | 17.11 | **Canlı arama parçalarında `/parca/...` dönüş adresi sızması:** `/parca/arama` ve `/parca/kullanicilar` canlı arama sonuçları içindeki formların gizli `donus` alanı parça adresini taşıyordu. | Dönem Projesi Bölüm 3 kısmi yenileme denetiminde | `PropertyController::searchFragment`, `AdminController::usersFragment` ve `ProfileController::toggleFavorite` (`returnPath`) düzeltildi (`WebTest::testLiveSearchFragmentsKeepPageReturnUrls`). |
| **15** | 18–19.11 | **CDN / İnternet bağımlılığı:** Bootstrap 5.3.3 ve Google Fonts dış sunuculardan yükleniyordu; internetsiz sunum ortamında arayüz stilsiz kalma riski vardı. | Sunum hazırlığı kontrolünde | `bootstrap.min.css` ve `bootstrap.bundle.min.js` `public/assets/` altına indirildi, `sourceMappingURL` satırları temizlendi, dış CDN/font bağlantıları kaldırıldı (`d27a27e`; `WebTest::testHomePageListsSeededProperties`). |

### Reddedilen Yapay Zekâ Önerileri Özeti
1. **Lovable React/Tailwind çıktısının projeye alınması** → *Reddedildi* (framework yasağı).
2. **Aşama 2'de varsayılan deponun MySQL'e çevrilmesi** → *Reddedildi* (Aşama 2 kuralı: veriler JSON dosyalarında; MySQL Aşama 3'e bırakıldı).
3. **Bildirim sayacı yenileme süresinin 15 sn olması** → *Değiştirildi* (ders kalıbı gereği 5 sn yapıldı).
4. **Sadece tarayıcıda çalışan oturum sayacı** → *Reddedildi* (güvenlik gereği karar sunucuya taşındı, `GET/POST /api/oturum`).
