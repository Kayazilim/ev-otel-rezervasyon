# EvOtel Test Raporu

> Bu rapor 15.12.2026 tarihli gerçek çalıştırmaların sonuçlarını toplar. Sayılar `composer test`, `composer test:mysql`,
> `composer izlenebilirlik`, `composer test:mysql:izlenebilirlik`, `composer analiz`, `composer stil` ve `php bin/kural-boz.php`
> çıktılarından alınmıştır; üretim kodu bu çalıştırmalarda değiştirilmemiştir; testlerde yalnızca `#[Group('FR-47')]`, `#[Group('NFR-20')]` ve `#[Group('NFR-21')]` öznitelikleri eklenmiştir (FR 47/47 ve NFR 20/21 kapsamı bu eklemelere dayanır). Gereksinim eşlemesinin ayrıntısı otomatik üretilen
> [izlenebilirlik.md](izlenebilirlik.md) ve [izlenebilirlik-mysql.md](izlenebilirlik-mysql.md) dosyalarındadır (elle düzenlenmez).

## 1. Özet

Tarih: 15.12.2026. Kaynak kodda hata bulunmadı; tüm kapılar geçti.

| Kontrol | Komut | Sonuç |
| --- | --- | --- |
| JSON deposu (varsayılan test kipi) | `composer test` | 358 test, 2102 doğrulama, 0 başarısız, 74 atlandı (MySQL kipine özgü testler), 01:02 |
| MySQL deposu | `composer test:mysql` | 358 test, 14430 doğrulama, 0 başarısız, 1 atlandı, 05:41 |
| PHPStan (seviye 6) | `composer analiz` | 290 dosya, `[OK] No errors` |
| PHPCS (PSR-12) | `composer stil` | 290 dosya, 0 hata, 0 uyarı (11,6 sn) |
| Kural bozma deneyi | `php bin/kural-boz.php` | 7 deneyin 7'sinde ilgili testler kırıldı (7/7); bozmadan önce ve geri yükledikten sonra 352/352 geçti |
| Satır kapsamı (NFR-16, hedef %90) | `composer kapsam` benzeri (`XDEBUG_MODE=coverage`) | Çekirdek servislerin hepsi %90 üzerinde (%94,44 – %100); proje toplamı %79,25 (4181/5276) |
| Eşzamanlılık (T-05, T-05b) | `vendor/bin/phpunit --group eszamanlilik` | 50 paralel istekte tam 1 başarı, 49 çakışma; JSON ve MySQL'de geçti |
| Yavaş test (NFR-21, VT-04) | `composer test:mysql:yavas` | `SampleDataDumpEquivalenceTest`: OK, 1 test, 6 doğrulama, 03:45, 276 MB (normal koşularda atlanır) |

Gereksinim kapsamı: FR 47/47 (%100), NFR 20/21 (%95), BR 30/30 (%100), AC 31/32 (%97), UC 5/5, CS 12/12, T 15/15; MySQL ders şartları VT-01…VT-08 8/8.

## 2. Test ortamı

| Öğe | Değer |
| --- | --- |
| İşletim sistemi | Windows 11 (10.0.26300) |
| PHP | 8.3.28 ZTS, Xdebug 3.4.7 (yalnızca kapsam ve izlenebilirlik koşularında) |
| PHPUnit | 11.5.57 (`phpunit.xml`: `failOnWarning`, `failOnRisky`, `beStrictAboutOutputDuringTests` açık) |
| MySQL | 8.4.7 (WAMP), `127.0.0.1:3306`, kullanıcı `root`, şifre boş |
| Test veritabanı | Varsayılan `evotel_test`. Bu raporun koşusunda ayrı bir geçici veritabanı (`evotel_kanit_test`) kullanıldı ve iş bitince silindi; `evotel` veritabanına dokunulmadı. Adı `_test` ile bitmeyen veritabanında testler çalışmaz. |
| Saat dilimi | `Europe/Istanbul` (`phpunit.xml`), bellek sınırı 512 MB |
| Test saati | Testlerde `FrozenClock` (1 Kasım 2026 10:00); sunucuda `SystemClock` |

Test dizinleri `phpunit.xml` içinde üç takıma bölünmüştür: `Birim` (`tests/Unit`), `Entegrasyon` (`tests/Integration`), `Eşzamanlılık` (`tests/Concurrency`). `src/Seed` kapsam dışıdır.

## 3. Test stratejisi

Testler bir piramit oluşturur: altta çok sayıda hızlı birim testi, ortada depo ve servis entegrasyonları, üstte web ve paralel süreç testleri.

| Katman | Yer | Ne sınanır | Nasıl |
| --- | --- | --- | --- |
| Birim | `tests/Unit` | Tarih aralığı, durum makinesi, iade ve fiyat stratejileri, çakışma servisi, ayarlar, mimari kuralları | `tests/Support/InMemory/` sahte depoları; veritabanı veya dosya yok |
| Entegrasyon | `tests/Integration` | Servis akışları, depo sözleşmesi, web istekleri, örnek veri üreteci, yedekleme | Geçici depo (`sys_get_temp_dir()` altında); JSON ve MySQL'de aynı paket |
| MySQL | `tests/Integration/MySql/`, `MySqlStorageTest` | ER uyumu, indeks ve EXPLAIN, kilit ve işlem, koşullu UPDATE, tetikleyici, görünüm, yordam, olay | `EVOTEL_TEST_STORAGE=mysql`; JSON kipinde atlanır (`#[Group('mysql')]`) |
| Eşzamanlılık | `tests/Concurrency` | 50 paralel istek, kısmi kesişme, iptal yarışı, JSON eşzamanlı yazma, arama başarımı | `tests/bin/rezervasyon-isci.php` ile ayrı PHP süreçleri; `#[Group('eszamanlilik')]` |
| Web | `WebTest`, `AnalyticsWebTest`, `PasswordResetWebTest`, `StorageDownWebTest` | Yönlendirme, rol ve CSRF denetimi, kaçışlama, form hataları, JSON uçları | PHPUnit içinde uygulama çekirdeği üzerinden; tarayıcı yok |
| Tarayıcı | [tarayici-test-raporu.md](tarayici-test-raporu.md) | Gerçek tarayıcıda 6 akış (misafir, müşteri, parola sıfırlama, ilan sahibi, yönetici, 375 px mobil) | Elle, Chrome DevTools ile; otomatik paketin parçası değildir |

Ortak ilkeler:

- **Sahte depolar:** çekirdek birim testleri `tests/Support/InMemory/` altındaki sınıflarla (örn. `InMemoryReservationRepository`, `InMemoryAnalyticsRepository`) çalışır; veritabanı gerektirmez.
- **Sabit saat:** `FrozenClock` her testte 1 Kasım 2026 10:00'dır; süre dolumu, iade günü ve geçmiş tarih kontrolleri saniye düzeyinde sınanır.
- **Geçici depolar:** entegrasyon testleri her test için `sys_get_temp_dir()` altında yeni bir veri klasörü kurar; gerçek `storage/` dizinine yazılmaz.
- **Aynı paket iki depoda:** aynı testler önce JSON (`composer test`), sonra MySQL (`composer test:mysql`) ile çalışır. Depo sözleşmesi `ReservationRepositoryContractTest` ile iki depoya birden uygulanır. Böylece JSON ve MySQL deposunun aynı sonucu verdiği kanıtlanır.
- **Gereksinime bağlama:** testler `#[Group('FR-18')]` gibi öznitelikler ve test adlarındaki kodlarla (`testT05…`, `testCs10…`) SRS koduna bağlanır; `composer izlenebilirlik` eşlemeyi üretir.

## 4. Sonuçlar (klasör bazında)

`vendor/bin/phpunit --list-tests` çıktısına göre test sayıları (toplam 358):

| Klasör | Test sayısı | JSON kipinde | MySQL kipinde |
| --- | ---: | --- | --- |
| `tests/Unit` | 124 | koşar | koşar |
| `tests/Integration` | 157 | koşar (MySQL'e özgü bazıları atlanır) | koşar |
| `tests/Integration/MySql` | 71 | `MigratorSplitTest` (11 test, veritabanı gerektirmez) koşar; kalanı atlanır | koşar |
| `tests/Concurrency` | 6 | koşar | koşar |
| **Toplam** | **358** | 2102 doğrulama, 74 atlandı | 14430 doğrulama, 1 atlandı |

Not: JSON kipinde atlanan 74 testin klasörlere dağılımı çalıştırma çıktısında ayrıca kaydedilmedi; atlama nedeni her testin `setUp`/ilk satırındaki `markTestSkipped` çağrısıdır (bkz. Bölüm 14). MySQL kipindeki tek atlanan test JSON deposuna özgü olanı olmalıdır (`SyntheticDataSeederTest::testJsonSeedLoadsOnlyTheHandMadeDemoData`: "JSON deposuna özgü"); bu eşleme junit dosyasından ayrıca doğrulanmadı.

MySQL ders şartlarının sonucu ([izlenebilirlik-mysql.md](izlenebilirlik-mysql.md), son çalıştırma: 306 test metodu, 305 geçti, 0 kaldı, 1 atlandı):

| Kod | Şart | Test | Sonuç |
| --- | --- | ---: | --- |
| VT-01 | MySQL bağlantısı (root, boş şifre, utf8mb4, InnoDB) | 3 | 3 geçti |
| VT-02 | 3NF tablolar ve ER uyumu, kısıtlar | 29 | 29 geçti |
| VT-03 | Tabloları oluşturan SQL dosyası | 18 | 18 geçti |
| VT-04 | Örnek veri dosyası | 10 | 10 geçti |
| VT-05 | En az bir JOIN'li sorgu | 22 | 22 geçti |
| VT-06 | İndeks kullanımı ve gerekçesi (EXPLAIN) | 7 | 7 geçti |
| VT-07 | Koşullu UPDATE ve etkilenen satır kontrolü | 5 | 5 geçti |
| VT-08 | Transaction ve satır kilidi | 12 | 12 geçti |

(Bu izlenebilirlik koşusunun kendisi 358 test, 14430 doğrulama, 1 atlandı olarak 5:12 sürdü. `SampleDataDumpEquivalenceTest` eklendikten sonraki son üretim: JSON 359 test / 2102 doğrulama / 75 atlandı; MySQL 359 test / 14430 doğrulama / 2 atlandı, 0 başarısız. Yeni atlanan, yalnızca `EVOTEL_TEST_SLOW=1` ile koşan tam hacim testidir.)

## 5. Gereksinim kapsamı

[izlenebilirlik.md](izlenebilirlik.md) dosyasının özeti (4 hikâye, 162 gereksinim, 306 test metodu):

| Tür | Toplam | Otomatik testi olan | Oran |
| --- | ---: | ---: | ---: |
| Fonksiyonel gereksinimler (FR) | 47 | 47 | %100 |
| Fonksiyonel olmayan gereksinimler (NFR) | 21 | 20 | %95 |
| İş kuralları (BR) | 30 | 30 | %100 |
| Kabul kriterleri (AC) | 32 | 31 | %97 |
| Kullanım senaryoları (UC) | 5 | 5 | %100 |
| Çekirdek problem senaryoları (CS) | 12 | 12 | %100 |
| Çekirdek problem test gereksinimleri (T) | 15 | 15 | %100 |

Hikâye bazında: US-01 (Konaklama Arama) 8/8 kod, US-02 (Rezervasyon Oluşturma ve Çakışma Önleme) 30/30, US-03 (İlan, Fiyat ve Takvim Yönetimi) 15/15, US-04 (İptal, İade ve Tarihlerin Serbest Kalması) 12/12.

**Gerekçeli eşleme:** her kod için "Neden bu testler?" sütunu, testin ne doğruladığını ve neyi doğrulamadığını açıkça yazar. Gerekçeler `tests/izlenebilirlik/gerekce-fr.php`, `gerekce-nfr-br.php` ve `gerekce-ac-uc-cs-t-vt.php` dosyalarından gelir. Üreteç, gerekçesi yazılmamış kod için uyarı verir; son çalıştırmada STDERR boştu ve "Gerekçesi yazılmamış kodlar" bölümü `yok` dedi. Tüm tablolar: [izlenebilirlik.md](izlenebilirlik.md).

**Testi olmayan kodlar ve nedenleri:**

| Kod | Gereksinim | Neden testsiz |
| --- | --- | --- |
| NFR-07 | Chrome, Firefox, Edge, Safari son iki sürüm ve mobil tarayıcılarda temel akışlar | Tarayıcı uyumluluğu otomatik testle ölçülemez; yalnızca Chrome'da elle denendi ([tarayici-test-raporu.md](tarayici-test-raporu.md)). Firefox, Edge ve Safari denenmedi. |
| AC-10 | Temel akışlar desteklenen masaüstü ve mobil tarayıcılarda kullanılabilir olmalı | NFR-07 ile aynı nedenle |

Ek olarak NFR-21 için "JSON" sütunu "atlandı" gösterir: bu gereksinim yalnızca MySQL kipinde sınanır (Bölüm 12). İzlenebilirlik tablosundaki "kısmi kapsam" notları (ör. FR-13 numara çakışmasında yeniden üretme, FR-21 pasife alınan ilanda mevcut rezervasyonlar, FR-07 puan filtresi) ilgili satırın gerekçe sütununda tek tek yazılıdır.

## 6. Çekirdek problem testleri

Çekirdek problem (çakışmasız rezervasyon, SRS Bölüm 4) için 12 senaryo (CS) ve 15 test gereksinimi (T) vardır; hepsinin otomatik testi bulunur.

| Kod | Konu | Ana test |
| --- | --- | --- |
| T-01 / CS-02 / CS-03 | SRS 4.2'deki 8 durumlu çakışma tablosu, kısmi kesişme, arka arkaya aralık | `DateRangeTest::testSrsOverlapTable`, `ReservationRepositoryContractTest::testOverlapQueryUsesHalfOpenInterval`, `ParallelReservationTest::testT06…` |
| T-02 | Tüm durum geçişleri (6x6 tablo) | `ReservationStateTest::testTransitionTable` |
| T-03 / CS-05 | Süresi dolmuş bekletme, görev çalışmadan yeni istek | `ReservationFlowTest::testT03LazyExpiryFreesNightsForNewRequest` |
| T-04 / CS-06 | Aynı idempotency anahtarıyla iki gönderim | `ReservationFlowTest::testT04SameIdempotencyKeyCreatesOneReservation` |
| T-05 / CS-01 | 50 paralel istek, aynı birim ve aralık | `ParallelReservationTest::testT05FiftyParallelRequestsCreateExactlyOneReservation` |
| T-06 | Paralel kısmi kesişen ve arka arkaya istekler | `ParallelReservationTest::testT06PartialOverlapOneWinsBackToBackBothWin` |
| T-07 / CS-12 | Gece yazılırken hata: tam geri alma | `ReservationFlowTest::testT07FailureWhileWritingNightsRollsBackEverything`, `MySqlConcurrencyTest::testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges` |
| T-08 | Arama ve rezervasyon aynı kuralı kullanır | `ReservationFlowTest::testT08SearchAndReservationUseTheSameRule` |
| T-09 / CS-08 | Rezervasyonlu geceyi kapatma reddi | `ReservationFlowTest::testT09HostCannotCloseReservedNights` |
| T-10 | JSON deposunda iki süreçten eşzamanlı yazma | `ParallelReservationTest::testT10ConcurrentWritesDoNotCorruptStorage` |
| T-11 | Tutarlılık denetimi: çift engelleyen kayıt yok | `LoggingAndAuditTest::testConsistencyAuditFindsADeliberateDoubleBooking`; örnek veri testleri |
| T-12 / T-13 | Fiyat matrisi, gecelik döküm ve yuvarlama | `PricingServiceTest` |
| T-14 | İade matrisi (üç politika, eşik öncesi ve sonrası) | `RefundServiceTest` |
| T-15 | Doluluk ve net gelir formülleri (BR-30) | `ReportServiceTest::testOccupancyAndNetRevenueMatchManualCalculation` |
| CS-04 | Fiyat ekranında beklerken başkası aynı geceleri alır | `ReservationFlowTest::testCs04StalePreviewIsRejectedAtConfirmation` |
| CS-07 | İptal sırasında başka müşteri aynı geceleri ister | `ParallelReservationTest::testCs07CancellationRacingWithNewRequestsNeverDoubleBooks` |
| CS-09 | Simüle ödeme başarısız | `ReservationFlowTest::testCs09FailedPaymentKeepsPendingThenRetryConfirms` |
| CS-10 | Onaylı modda 24 saat sonrası onay | `ReservationFlowTest::testCs10HostCannotApproveAfter24Hours` |
| CS-11 | Yönetici ilanı kaldırırken rezervasyon | `ReservationFlowTest::testCs11AdminRemovalCancelsFutureReservationsWithFullRefund` |

SRS referans tutarları, gerçek testlerle doğrulanır:

- **AC-23 = 4.420,00 TL:** `PricingServiceTest::testAc23SeasonAndWeekendNightlyBreakdown`: 9–12 Temmuz 2027 için gecelik 1.560,00 + 1.560,00 + 1.300,00 TL.
- **AC-24 = 9.523,80 TL:** `PricingServiceTest::testAc24LongStayDiscountAndTax`: 7 gecede %10 indirim (−962,00 TL) ve vergili toplam. İade tarafında aynı tutar `RefundServiceTest::testSrsExampleAmounts` ile sınanır (4.761,90 TL iade + 4.761,90 TL kesinti).

Bazı CS senaryoları gerçek yarış değil, ardışık adımlarla kurulur: CS-04, CS-06, CS-08 ve CS-11 (bkz. Bölüm 14).

## 7. Eşzamanlılık

Test: `tests/Concurrency/ParallelReservationTest.php`. Her işçi ayrı PHP süreci olarak `tests/bin/rezervasyon-isci.php` ile başlatılır.

| Test | Senaryo | Beklenen | JSON | MySQL |
| --- | --- | --- | --- | --- |
| T-05 `testT05FiftyParallelRequestsCreateExactlyOneReservation` | 50 paralel süreç, aynı birim, 10–13 Kasım | Tam **1 başarı, 49 çakışma**; 1 rezervasyon, 3 gece kaydı, boş tutarlılık denetimi | Geçti | Geçti |
| T-05b `testT05bWithAppChecksDisabledTheUniqueConstraintAloneAllowsOnlyOne` | Uygulama kontrolleri kapalı; yalnızca `UNIQUE(unit_id, night_date)` | Tam 1 başarı, 49 UNIQUE reddi | Geçti (1 test, 55 doğrulama) | Geçti (1 test, 55 doğrulama) |

`--filter testT05` komutu her iki testi de kapsar (2 test, 111 doğrulama; hem JSON hem MySQL'de geçti). İşçiler çıktıyı `assertCount(1)` ve `assertCount(49)` ile denetlenir.

Diğer eşzamanlılık testleri: T-06 (kısmi kesişmede 1, arka arkaya aralıkta 2 başarı), CS-07 (1 iptal + 10 yeni istek, en çok 1 kazanan), T-10 (JSON'da iki süreç 40'ar bildirim yazar, 80 kayıt, benzersiz kimlik), NFR-01 (50 paralel arama, p95 < 3 sn). MySQL tarafında `MySqlConcurrencyTest` ve `MySqlStorageTest` kilit, 0 etkilenen satır ve geri alma davranışını iki gerçek bağlantıyla sınar.

Eşzamanlılık grubu (`eszamanlilik`) kapsam ve kural bozma koşularında hariç tutulur; ayrı çalıştırılır (Bölüm 13).

## 8. Kural bozma deneyi

`php bin/kural-boz.php`, çekirdek bir kuralı kaynak kodda geçici olarak bozar, testleri çalıştırır, kırılanları kaydeder ve dosyayı geri yükler. Bozmadan önce 352 test geçti; geri yüklendikten sonra 352 test yine geçti; `git status` farkı yalnızca [kural-bozma-deneyi.md](kural-bozma-deneyi.md). Sonuç: **7/7 deney yakalandı**.

| Deney | Bozulan kural | Kırılan test |
| --- | --- | ---: |
| `yari-acik-aralik` | BR-11/BR-13: çıkış günü başka misafirin girişi olabilir | 2 |
| `suresi-dolan-bekletme` | BR-12/BR-15: süresi dolan Beklemede kayıt geceleri engellemez | 7 |
| `hafta-sonu` | BR-23: hafta sonu Cuma ve Cumartesi gecesi | 5 |
| `uzun-konaklama` | BR-24: ulaşılan en yüksek eşik uygulanır | 1 (`testLongStayThresholds`) |
| `iade-orani` | BR-17: Orta politikada 5 gün ve üzeri %100 | 1 |
| `kosullu-guncelleme` | Koşullu güncelleme (durum hâlâ beklenen değerse) | 1 |
| `gece-benzersizligi` | `UNIQUE(birim, gece)` son savunma | 3 |

Her deneyin bozulan satırı ve kırılan test adları [kural-bozma-deneyi.md](kural-bozma-deneyi.md) dosyasındadır. Tek deney sunumda canlı gösterilebilir: `php bin/kural-boz.php --deney=hafta-sonu`.

## 9. Satır kapsamı (NFR-16, hedef %90)

Ölçüm: `XDEBUG_MODE=coverage`, eşzamanlılık grubu hariç (352 test, 74 atlandı, JSON kipi). Toplam satır kapsamı %79,25 (4181/5276); hedef yalnızca çekirdek servisler içindir.

| Servis | Kapsam | Satır | Hedef (%90) |
| --- | ---: | --- | --- |
| `AnalyticsService` | %100 | 39/39 | geçti |
| `ReservationStateMachine` | %100 | 13/13 | geçti |
| `RefundService` | %100 | 21/21 | geçti |
| `ReservationService` | %99,71 | 348/349 | geçti |
| `ReportService` | %98,73 | 78/79 | geçti |
| `AvailabilityService` | %98,44 | 63/64 | geçti |
| `PricingService` | %96,77 | 30/31 | geçti |
| `BookingConflictService` | %96,36 | 106/110 | geçti |
| `PaymentService` | %94,44 | 34/36 | geçti |

NFR-16'nın dört çekirdek servisi (`BookingConflictService`, `ReservationService`, `AvailabilityService`, `PricingService`) izlenebilirlik üretecinin kapsam tablosunda da yer alır: %96,4, %99,7, %98,4, %96,8. Kapsam MySQL kipinde ölçülmedi; MySQL'e özgü depo sınıfları bu ölçümün dışında kalır. Ayrıntılı HTML kapsam raporu `composer kapsam` ile `coverage/` altına yazılır.

## 10. Kod kalitesi

| Araç | Komut | Sonuç |
| --- | --- | --- |
| PHPStan seviye 6 | `composer analiz` | 290 dosya, `[OK] No errors` |
| PHPCS PSR-12 | `composer stil` | 290 dosya, 0 hata, 0 uyarı |
| Mimari testler | `tests/Unit/ArchitectureTest.php` | Controller depoya doğrudan erişmez, servis yalnızca depo arayüzünü bilir, PDO yalnızca `src/Repository/MySql` içinde, her arayüzün hem Json hem MySql uygulaması var, framework yok, görünümler yalnızca verilen veriyi çizer (6 test, NFR-08) |

## 11. Diğer testler

### 11.1 Tarayıcı testi

[tarayici-test-raporu.md](tarayici-test-raporu.md) (07.12.2026, Chrome DevTools, yerel PHP sunucusu): 6 akış tamamlandı (misafir, müşteri, parola sıfırlama ve posta kutusu, ilan sahibi, yönetici, 375 px mobil). 4 bulgu çıktı: takvim yenilemede `&amp;` çift kaçış (yüksek), eksik `favicon.ico` 404, canlı aramada özet metninin güncellenmemesi, `/profil` parola formu uyarısı. Dördü de düzeltilip Chrome'da yeniden doğrulandı. Not: rapordaki "255 test" sayısı o günün (07.12) kalite kapısı çıktısıdır; güncel sayı bu raporun Bölüm 1'idir.

### 11.2 13.11 otomatik form taraması

[hata-kayitlari.md](hata-kayitlari.md) kaynak cümlesi: "13.11 denetiminde uygulama, gerçek veriye dokunmadan geçici bir veri klasörüyle çalıştırıldı. Dört rolle (misafir, müşteri, ilan sahibi, yönetici) her sayfa geçersiz tarih, sayı, dizi ve uzun metinle istendi (7332 istek), her form tuhaf alan değerleriyle gönderildi (1351 istek). Başka kullanıcının ilanını, odasını, fiyat kuralını, takvimini ve rezervasyonunu değiştirme denemelerinin (23 deneme) hepsi 403 ile reddedildi; veri dosyaları değişmedi."

Bu tarama otomatik pakete dahil değildir; bulduğu hatalar (H-05…H-08) için regresyon testleri pakete eklenmiştir.

### 11.3 Hata kayıtları ve yakalayan testler

| No | Hata | Yakalayan test |
| --- | --- | --- |
| H-01 | "Müsait değil" yanıtı dolu geceyi söylemiyordu | `BookingConflictServiceTest::testUnavailableNightsNameOnlyTheTakenNights`, `WebTest::testUnavailableAnswerNamesTheTakenNights` |
| H-02 | Parola sıfırlama bağlantısı 60 dakikadan sonra da formu açıyordu | `AuthServiceTest::testResetLinkValidityIsCheckedFirstAndExplained`, `PasswordResetWebTest::testExpiredOrUsedLinkShowsAMessageInsteadOfTheForm` |
| H-03 | Sıfırlama e-postası görünmüyordu, kayıtsız adreste de "gönderildi" deniyordu | `PasswordResetWebTest` (5 test), `FileMailerTest::testFailureIsReportedInsteadOfPretendingTheMailWasSent`, `FileMailboxTest`, `SmtpMailerTest` |
| H-04 | Gönderilen şikâyetin nereye düştüğü belli değildi | `ComplaintFlowTest::testComplaintLandsInTheAdminInboxAndNotifiesEveryActiveAdmin`, `testAdminAnswerReachesTheSenderAndMyComplaintsShowsOnlyOwnComplaints`, `testSubmittingFromTheWebRedirectsToMyComplaints` |
| H-05 | Adreste dizi değeri sayfaya PHP uyarısını dosya yoluyla basıyordu | `WebTest::testArrayValuesInTheQueryStringDoNotLeakWarnings`, `KernelTest::testWarningsBecomeExceptions` |
| H-06 | Takvimde geçersiz ay sunucu hatası veriyordu | `WebTest::testHostCalendarShowsThisMonthForAnInvalidMonth` |
| H-07 | Aynı vergi ve aynı uzun konaklama eşiği tekrar eklenebiliyordu | `PriceRuleServiceTest::testSameTaxCannotBeAddedTwice`, `testSameLongStayThresholdCannotBeAddedTwice` |
| H-08 | Listede olmayan seçim değeri varsayılana dönüyordu | `WebTest::testUnknownChoiceValuesAreRejectedInsteadOfDefaulted` |
| H-09 | Profilden parola değişince eski sıfırlama bağlantısı geçerli kalıyordu | `AuthServiceTest::testChangingThePasswordInvalidatesOpenResetLinks` |
| H-10 | Şikâyette ilan, rezervasyonun ilanıyla uyuşmasa da kayıt açılıyordu | `ComplaintFlowTest::testPropertyMustMatchTheReservation` |
| H-11 | Örnek veri aynı gün farklı kurulum saatinde farklı çıkıyordu | `SyntheticDataSeederTest::testSeedResultDoesNotDependOnTheTimeOfDay` (yalnızca MySQL kipi) |

Ayrıntılar (belirti, yeniden üretme, kök neden, düzeltme, PR): [hata-kayitlari.md](hata-kayitlari.md). Aynı dosyadaki "Önceki incelemelerde bulunan hatalar" tablosunda (09–12.11) ayrıca 9 kayıt vardır; biri, kural bozma deneyinin depo sözleşme testinin eksik olduğunu göstermesidir ve o test sonradan eklenmiştir.

## 12. Yeni özelliklerin testleri

### FR-47 Gelişmiş yönetici analizleri

Şehir performansı (RANK), aylık trend (LAG), ilan bazında iptal/ret/süresi dolan oranı, en çok harcayan müşteriler (NTILE).

| Test sınıfı | Ne sınar |
| --- | --- |
| `AnalyticsRepositoryTest` | Eşit gelirli şehirlerde RANK (Artvin/Ordu sıra 3), boş ayların 0 olması, ilk ayın LAG değerinin null olması, en az rezervasyon eşiği, NTILE çeyrekleri ve çeyreğin LIMIT'ten önce hesaplanması, şehir net gelir toplamının rapor toplamına eşitliği |
| `AnalyticsServiceTest` | Değişimin baz puan olarak yuvarlanması (+%50 = 5000), önceki ay 0 ise tanımsız, iptal oranı sıralaması, dönem doğrulaması (geçersiz dönem, 2 yıldan uzun dönem), müşteri sınırının depoya iletilmesi; `InMemoryAnalyticsRepository` ile |
| `AnalyticsWebTest` | Yönetici sayfasında dört analiz bölümü, `@evotel.test` e-postasının görünmemesi, müşteri ve ilan sahibi için 403 |
| `MySqlAnalyticsTest` (yalnızca MySQL) | JSON ve MySQL depolarının üç dönemde aynı sonucu vermesi; `database/sorgular/analiz-*.sql` dosyalarının depo sorgularıyla aynı satırları vermesi; JOIN, GROUP BY, pencere fonksiyonu ve EXPLAIN'de indeks kullanımı |

`AnalyticsService` satır kapsamı %100'dür (39/39). Eşikler `config/app.php` içindeki `analiz_*` ayarlarından gelir; doğrudan "ayar okunuyor" testi yoktur, `AnalyticsServiceTest` değerlerin depoya iletildiğini dolaylı sınar. İzlenebilirlik tablosunda FR-47 için 22 testten 19'u JSON kipinde koşar (3'ü MySQL'e özgü).

### NFR-20 Veritabanı düzeyinde bütünlük savunması ve nesneler

`005_gelismis.sql`: 3 tetikleyici, 3 görünüm, `sp_doluluk_gelir_raporu`, `ev_temizlik` olayı; `006_analiz_indeksleri.sql`: `ix_reservations_checkin`. Hepsi ek katmandır; uygulama kuralları ayrıca sınanır.

| Test sınıfı | Ne sınar |
| --- | --- |
| `MySqlAdvancedObjectsTest` | Son durumlardan çıkışın ve tabloda olmayan geçişin tetikleyiciyle reddi (geçerli geçişler geçer), `total_price` değişmezliği, fiziksel ilan silme engeli (bakım temizliği hariç), tetikleyici zamanlamaları, 3 görünümün sayıları ve JOIN'leri, yordamın `reportRows` ve SQL dosyasıyla eşitliği, geçersiz dönemin reddi, olayın yalnızca süresi geçmiş jeton ve eski giriş kilitlerini silmesi, rezervasyonlara dokunmaması, `migrate:fresh` akışı |
| `MigratorSplitTest` (11 test, veritabanı gerektirmez) | `DELIMITER` bloklarının bölünmesi, 005 dosyasının 3 görünüm + 1 yordam + 3 tetikleyici + 1 olay üretmesi, 001–004'ün eski bölücüyle aynı sonucu vermesi, belgelenmiş sınırlamalar |
| `MySqlQueryIndexTest::testEveryMigrationIndexExistsInTheDatabaseAndIsDocumentedWithItsReason` | 006'daki indeksin veritabanında ve `docs/veritabani.md` gerekçe tablosunda bulunması |
| `MySqlSchemaErTest` | `schema.sql` ile 001–006 migrationlarının tutarlılığı, ER'in veritabanıyla birebir uyumu (tablo, sütun, PK, FK, UK, ENUM); `testCleanupEventIsEnabledInFreshSqlFileDatabase` |

NFR-20, izlenebilirlik tablosunda 29 testten 11'i JSON kipinde koşar (`MigratorSplitTest`); kalan 18 test MySQL gerektirir.

### NFR-21 Örnek verinin tekrarlanabilirliği

| Test | Ne sınar |
| --- | --- |
| `SyntheticDataSeederTest::testSeedResultDoesNotDependOnTheTimeOfDay` | Aynı gün 00:30, 04:28, 12:04 ve 23:50 kurulumlarında tablo sayıları, durum dağılımları, tutar toplamları, kullanıcı listesi birebir aynı (H-11 regresyonu) |
| `testTheSameSeedProducesTheSameListingsAndStays` | Sabit tohumla iki kurulumun aynı özeti vermesi |
| `testThreeYearHistoryIsRealisticAndConsistent` | Yaklaşık 3 yıllık geçmiş, mevsimsellik, boş tutarlılık denetimi (T-11) |
| `testRolesAndAdminAndPaymentScenariosAreRepresented` | Üç rol, kısıtlı hesap, yönetici işlemleri, başarısız ve yeniden denenen ödeme, kaldırılmış ilan |
| `testSyntheticDataIsAddedOnTopOfTheDemoDataAndStaysConsistent`, `testAmountsStatusesAndTimestampsFollowTheBusinessRules` | Demo veri üstüne eklenme, iş kuralı uyumu (toplam = kalem toplamı vb.) |
| `MySqlSchemaErTest::testSampleDataHasNoDoubleBookedNightsOrOverlappingBlockingReservations` ve `…NoOrphanRows…` | `schema.sql` + `ornek-veri.sql` yolunda 0 ihlal, yetim satır yok |
| `SampleDataDumpEquivalenceTest::testDumpImportGivesTheSameDataAsMigrateFresh` (yavaş test, `#[Group('mysql')]`, VT-04, NFR-21) | Tam hacimde `DemoSeeder`'ı `ornek-veri.sql` başlığındaki üretim gününe (2026-12-15 12:00) dondurulmuş saatle çalıştırır, parmak izini alır (sayılar, durum dağılımları, toplam tutar, rezervasyon başına birim/giriş/çıkış/durum/tutar, kullanıcı e-posta ve durumu, kaldırılan ilan; zaman damgaları hariç); tabloları boşaltıp `ornek-veri.sql`'i içe aktarır ve parmak izlerinin aynı çıktığını doğrular. İçe aktarılan veride her kullanıcı rolü ve her durum/tür değeri (kullanıcı durumu, rezervasyon, ilan, birim, ödeme, yorum denetimi, şikâyet, takvim, fiyat kuralı türü, ek fiyat kuralı türü) en az bir kayıtla bulunur |

NFR-21'in tamamı yalnızca MySQL kipinde sınanır (izlenebilirlik tablosunda JSON sütunu "atlandı"). Yeni eşdeğerlik testi yavaştır: yalnızca `EVOTEL_TEST_SLOW=1` ile koşar, komut `composer test:mysql:yavas`. 15.12.2026 sonucu: OK (1 test, 6 doğrulama), 03:45, 276 MB; veri sayıları kullanıcı 655, ilan 88, birim 280, rezervasyon 27.749, gece 13.349, ödeme 28.196, yorum 13.147, şikâyet 129, denetim 75.354. Normal `composer test` ve `composer test:mysql` bu testi atlar (atlanan sayısı bir artar). Tek bilinçli istisna ödeme durumu `beklemede`dir: simüle ödeme eşzamanlı sonuçlanır, kaynak kodda `PaymentStatus::Beklemede` hiç yazılmaz, ENUM değeri gerçek sağlayıcı için ayrılmıştır; örnek veride üretmek uygulamanın asla oluşturmadığı kayıt uydurmak olurdu. Durum kapsamı denetimi, küçük hacimli testte (6 ilan) taslak/pasif ilan, pasif birim, çözüldü/reddedildi şikâyet çıkmadığı için tam hacimli teste konmuştur. H-11 düzeltmesi sırasında dört kurulum saatinde yapılan elle parmak izi karşılaştırması [hata-kayitlari.md](hata-kayitlari.md) içinde yazılıdır.

## 13. Testleri çalıştırma

```
composer install
composer test                       # JSON kipi, tüm paket (eşzamanlılık dahil)
composer test:hizli                 # eşzamanlılık grubu hariç
composer test:mysql                 # MySQL kipi (WAMP MySQL açık olmalı)
composer test:mysql:yavas           # yavaş MySQL testi (EVOTEL_TEST_SLOW=1): ornek-veri.sql eşdeğerliği, tam hacim, yaklaşık 4 dk
composer analiz                     # PHPStan seviye 6
composer stil                       # PHPCS PSR-12
composer kapsam                     # satır kapsamı (Xdebug gerekir), HTML: coverage/
composer izlenebilirlik             # docs/izlenebilirlik.md üretir
composer test:mysql:izlenebilirlik  # docs/izlenebilirlik-mysql.md üretir
php bin/kural-boz.php               # kural bozma deneyi (docs/kural-bozma-deneyi.md üretir)
```

Belirli gruplar ve filtreler:

```
vendor/bin/phpunit --group FR-18
vendor/bin/phpunit --group eszamanlilik
vendor/bin/phpunit --filter testT05
EVOTEL_TEST_STORAGE=mysql vendor/bin/phpunit --group VT-07
```

MySQL notları: bağlantı `127.0.0.1:3306`, kullanıcı `root`, şifre boş. Testler `evotel_test` veritabanını kullanır; farklı ad için `EVOTEL_TEST_DB_NAME`, farklı port için `EVOTEL_TEST_DB_PORT` ortam değişkeni verilir. Veritabanı adı `_test` ile bitmelidir; testler tabloları boşaltır. `docs/izlenebilirlik*.md` ve `docs/kural-bozma-deneyi.md` elle düzenlenmez; ilgili komutla yeniden üretilir.

## 14. Bilinen sınırlamalar

**Atlanan testler ve nedenleri**

- JSON kipinde 74 test atlanır: MySQL'e özgü testler (`tests/Integration/MySql/` içinde `MigratorSplitTest` dışındakiler, `MySqlStorageTest`, `SyntheticDataSeederTest` içindeki MySQL kipi testleri). Neden: sentetik veri ve MySQL nesneleri yalnızca MySQL'de vardır (kullanıcı kararı: JSON deposuna sentetik veri eklenmez). Çözüm: `composer test:mysql`.
- MySQL kipinde 1 test atlanır: JSON deposuna özgü test (`SyntheticDataSeederTest::testJsonSeedLoadsOnlyTheHandMadeDemoData`: "JSON deposuna özgü"). `SettingsTest` içindeki bir test de `EVOTEL_STORAGE` ortam değişkeni tanımlıysa atlanır.
- Eşzamanlılık grubu (6 test) kapsam ve kural bozma koşularında bilinçli olarak hariçtir (352 test); `composer test` ve `composer test:mysql` bunları çalıştırır.

**Ölçülmeyenler / otomatik sınanmayanlar**

- NFR-07 ve AC-10 (çoklu tarayıcı uyumu): yalnızca Chrome'da elle denendi.
- NFR-12: etiket ve `onchange` denetimi otomatiktir; 4,5:1 kontrast ve klavye gezintisi elle denetime bağlıdır (Lighthouse/axe çalıştırılmadı).
- NFR-13: kilit ayarları sınanır; rezervasyon oluşturmada p95 < 2 sn başarım ölçümü yapılmadı. NFR-01 arama başarımı yerel makinede ölçen bir testtir (`eszamanlilik` grubu), makineye bağlıdır.
- NFR-15: girişte `session_regenerate_id` ve çerez bayrakları için otomatik test yoktur (kod incelemesi). NFR-14: tüm SQL ifadelerinin hazırlanmış olması otomatik doğrulanmaz; yalnızca SQL'in `src/Repository/MySql` ile sınırlı olduğu denetlenir.
- CS-04, CS-06, CS-08, CS-11: gerçek eşzamanlı yarış değil, ardışık adımlarla kurulmuş senaryolardır. CS-12'de gerçek sunucu kesilmesi değil enjekte edilmiş hata kullanılır.
- 3NF'nin kendisi otomatik sınanmaz; ER ile veritabanı uyumu (`MySqlSchemaErTest`) sınanır, normalizasyon gerekçesi `docs/tasarim.md` Bölüm 3'tedir.
- Kapsam yalnızca JSON kipinde ölçüldü; proje toplamı %79,25'tir (hedef çekirdek servisler içindir).
- NFR-21 uygunluk ölçütü (4): ödeme durumu `beklemede` örnek veride bilinçli olarak yoktur (simüle ödeme eşzamanlı sonuçlanır, uygulama bu durumu hiç oluşturmaz; ENUM değeri gerçek sağlayıcı için ayrılmıştır). Diğer durum/tür değerleri ve `ornek-veri.sql` eşdeğerliği `SampleDataDumpEquivalenceTest` ile sınanır; bu test yavaştır (yaklaşık 4 dk) ve yalnızca `composer test:mysql:yavas` ile koşar, normal koşularda atlanır.
- FR-47 eşikleri (`analiz_*`) için ayrı bir "ayar okunuyor" testi yoktur; dolaylı sınanır.

**Performans notu (006)**

[veritabani.md](veritabani.md) bölüm 8.6: `006_analiz_indeksleri.sql` ile eklenen `ix_reservations_checkin`, yaklaşık 27,7 bin rezervasyonlu veride müşteri segmenti ve iptal/ret oranı sorgularının taradığı satırı 26.863'ten 726'ya indirir (süre 97 → 89 ms ve 10 → 3 ms). **Aylık trend sorgusunu yavaşlatır:** 138 → 213 ms, çünkü optimize edici 12 ay için 12 ayrı aralık denetimi seçer. Çözüm olarak indeksi kaldırmak yerine sorgunun tek aralık taramasıyla yeniden yazılması önerilmiştir; bu değişiklik yapılmadı. Bu ölçüm tek makinede ve 5 çalıştırmanın ortancasıdır; otomatik teste bağlı değildir.

**Belge notu**

[izlenebilirlik.md](izlenebilirlik.md) başlığındaki "SRS v2.3" ifadesi üretecin sabit metniydi; üreteç (`bin/izlenebilirlik.php`) düzeltildi ve dosya yeniden üretildi, başlık artık "SRS v2.4" der. Testi olmayan kodların (NFR-07, AC-10) "Neden bu testler?" sütununda artık nedeni yazar.
