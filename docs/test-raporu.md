# EvOtel Test Raporu

> Bu rapor 15.12.2026 tarihli gerçek çalıştırmaların sonuçlarını toplar. Sayılar `composer test`, `composer test:mysql`,
> `composer izlenebilirlik`, `composer test:mysql:izlenebilirlik`, `composer analiz`, `composer stil` ve `php bin/kural-boz.php`
> çıktılarından alınmıştır; üretim kodu bu çalıştırmalarda değiştirilmemiştir; testlerde yalnızca `#[Group('FR-47')]`, `#[Group('NFR-20')]` ve `#[Group('NFR-21')]` öznitelikleri eklenmiştir (FR 47/47 ve NFR 20/21 kapsamı bu eklemelere dayanır). Gereksinim eşlemesinin ayrıntısı otomatik üretilen
> [izlenebilirlik.md](izlenebilirlik.md) ve [izlenebilirlik-mysql.md](izlenebilirlik-mysql.md) dosyalarındadır (elle düzenlenmez).

## 1. Özet

Tarih: 15.12.2026. Kaynak kodda hata bulunmadı; tüm kapılar geçti.

| Kontrol | Komut | Sonuç |
| --- | --- | --- |
| JSON deposu (varsayılan test kipi) | `composer test` | 413 test, 3030 doğrulama, 0 başarısız, 75 atlandı (MySQL kipine özgü testler) |
| MySQL deposu | `composer test:mysql` | 390 test, 14.810 doğrulama, 0 başarısız, 2 atlandı — kullanıcının terminalinde PR #100 sonrası ölçüm (CSV/çerez/composersiz değişikliği öncesi ölçüm; sonrasında yeniden koşulmadı) |
| PHPStan (seviye 6) | `composer analiz` | 309 dosya, `[OK] No errors` |
| PHPCS (PSR-12) | `composer stil` | 309 dosya, 0 hata |
| Kural bozma deneyi | `php bin/kural-boz.php` | 7 deneyin 7'sinde ilgili testler kırıldı (7/7); geri yükledikten sonra 407 test geçti |
| Satır kapsamı (NFR-16, hedef %90) | `composer kapsam` benzeri (`XDEBUG_MODE=coverage`) | Çekirdek servislerin hepsi %90 üzerinde (%94,44 – %100); proje toplamı %79,25 (4181/5276) |
| Eşzamanlılık (T-05, T-05b) | `vendor/bin/phpunit --group eszamanlilik` | 50 paralel istekte tam 1 başarı, 49 çakışma; JSON ve MySQL'de geçti |
| Yavaş test (NFR-21, VT-04) | `composer test:mysql:yavas` | `SampleDataDumpEquivalenceTest`: OK, 1 test, 6 doğrulama, 03:45, 276 MB (normal koşularda atlanır) |

Gereksinim kapsamı: FR 47/47 (%100), NFR 20/21 (%95), BR 30/30 (%100), AC 31/32 (%97), UC 5/11 (%45), CS 12/12, T 15/15; MySQL ders şartları VT-01…VT-08 8/8.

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

Toplam 413 test JSON kipinde, 390 test MySQL kipinde (MySQL: CSV/çerez/composersiz değişikliği öncesi ölçüm). Klasör bazında dağılım bu son koşuda yeniden listelenmedi (`--list-tests` çıktısı kanıt dosyasında yok); bu nedenle klasör sütunları "—" bırakıldı:

| Klasör | Test sayısı | JSON kipinde | MySQL kipinde |
| --- | ---: | --- | --- |
| `tests/Unit` | — | koşar | koşar |
| `tests/Integration` | — | koşar (MySQL'e özgü bazıları atlanır) | koşar |
| `tests/Integration/MySql` | — | `MigratorSplitTest` (veritabanı gerektirmez) koşar; kalanı atlanır | koşar |
| `tests/Concurrency` | — | koşar | koşar |
| **Toplam** | **413** (MySQL: 390) | 3030 doğrulama, 75 atlandı | 14810 doğrulama, 2 atlandı |

Not: JSON kipinde atlanan 75 testin klasörlere dağılımı çalıştırma çıktısında ayrıca kaydedilmedi; atlama nedeni testlerin `setUp`/ilk satırındaki `markTestSkipped` çağrısıdır (bkz. Bölüm 14).

MySQL kipinde atlanan 2 test, `kanit-ozet.txt` `MySQL_atlanan` satırına göre şunlardır:

| Test | Atlama nedeni |
| --- | --- |
| `Tests\Integration\MySql\SampleDataDumpEquivalenceTest::testDumpImportGivesTheSameDataAsMigrateFresh` | Tam hacim testi; yalnızca `EVOTEL_TEST_SLOW=1` / `composer test:mysql:yavas` ile koşar (yaklaşık 3:45) |
| `Tests\Integration\SyntheticDataSeederTest::testJsonSeedLoadsOnlyTheHandMadeDemoData` | JSON deposuna özgü; MySQL kipinde anlamsız |

MySQL ders şartlarının sonucu ([izlenebilirlik-mysql.md](izlenebilirlik-mysql.md), son çalıştırma: 335 test, MySQL kipinde 333 geçti, 0 kaldı, 2 atlandı; 8/8 VT kodunda test var):

| Kod | Şart | Test | Sonuç |
| --- | --- | ---: | --- |
| VT-01 | MySQL bağlantısı (root, boş şifre, utf8mb4, InnoDB) | 3 | 3 geçti |
| VT-02 | 3NF tablolar ve ER uyumu, kısıtlar | 29 | 29 geçti |
| VT-03 | Tabloları oluşturan SQL dosyası | 18 | 18 geçti |
| VT-04 | Örnek veri dosyası | 11 | 10 geçti, 1 atlandı (`SampleDataDumpEquivalenceTest`, yavaş test) |
| VT-05 | En az bir JOIN'li sorgu | 22 | 22 geçti |
| VT-06 | İndeks kullanımı ve gerekçesi (EXPLAIN) | 7 | 7 geçti |
| VT-07 | Koşullu UPDATE ve etkilenen satır kontrolü | 5 | 5 geçti |
| VT-08 | Transaction ve satır kilidi | 11 | 11 geçti |

(Son kanıt koşusu: JSON 413 test / 3030 doğrulama / 75 atlandı; MySQL 390 test / 14.810 doğrulama / 2 atlandı, 0 başarısız (CSV/çerez/composersiz değişikliği öncesi ölçüm). İzlenebilirlik üreteci: 361 test metodu.)

## 5. Gereksinim kapsamı

[izlenebilirlik.md](izlenebilirlik.md) dosyasının özeti (4 hikâye, 168 gereksinim, 361 test metodu; JSON kipinde 75 test atlandı):

| Tür | Toplam | Otomatik testi olan | Oran |
| --- | ---: | ---: | ---: |
| Fonksiyonel gereksinimler (FR) | 47 | 47 | %100 |
| Fonksiyonel olmayan gereksinimler (NFR) | 21 | 20 | %95 |
| İş kuralları (BR) | 30 | 30 | %100 |
| Kabul kriterleri (AC) | 32 | 31 | %97 |
| Kullanım senaryoları (UC) | 11 | 5 | %45 |
| Çekirdek problem senaryoları (CS) | 12 | 12 | %100 |
| Çekirdek problem test gereksinimleri (T) | 15 | 15 | %100 |

Hikâye bazında: US-01 (Konaklama Arama) 8/8 kod, US-02 (Rezervasyon Oluşturma ve Çakışma Önleme) 30/30, US-03 (İlan, Fiyat ve Takvim Yönetimi) 15/15, US-04 (İptal, İade ve Tarihlerin Serbest Kalması) 12/12.

**Gerekçeli eşleme:** her kod için "Neden bu testler?" sütunu, testin ne doğruladığını ve neyi doğrulamadığını açıkça yazar. Gerekçeler `tests/izlenebilirlik/gerekce-fr.php`, `gerekce-nfr-br.php` ve `gerekce-ac-uc-cs-t-vt.php` dosyalarından gelir. Üreteç, gerekçesi yazılmamış kod için uyarı verir; son çalıştırmada STDERR boştu ve "Gerekçesi yazılmamış kodlar" bölümü `yok` dedi. Tüm tablolar: [izlenebilirlik.md](izlenebilirlik.md).

**Testi olmayan kodlar ve nedenleri:**

| Kod | Gereksinim | Neden testsiz |
| --- | --- | --- |
| NFR-07 | Chrome, Firefox, Edge, Safari son iki sürüm ve mobil tarayıcılarda temel akışlar | Tarayıcı uyumluluğu otomatik testle ölçülemez; yalnızca Chrome'da elle denendi ([tarayici-test-raporu.md](tarayici-test-raporu.md)). Firefox, Edge ve Safari denenmedi. |
| AC-10 | Temel akışlar desteklenen masaüstü ve mobil tarayıcılarda kullanılabilir olmalı | NFR-07 ile aynı nedenle |
| UC-06…UC-11 | Üyelik ve giriş, rezervasyon ve profil yönetimi, yorum ve şikâyet, yönetici denetimi, doluluk ve gelir raporu, otomatik durum geçişi | Arayüz/süreç senaryolarıdır; `izlenebilirlik.md` bunlara doğrudan test bağlamaz (ilgili FR/AC kodları ayrı ayrı testlidir). Elle (sunum senaryosu, kod incelemesi) doğrulanır. |

Ek olarak NFR-21 için "JSON" sütunu "atlandı" gösterir: bu gereksinim yalnızca MySQL kipinde sınanır (Bölüm 12). İzlenebilirlik tablosundaki "kısmi kapsam" notları (ör. FR-13 numara çakışmasında yeniden üretme, FR-21 pasife alınan ilanda mevcut rezervasyonlar, FR-07 puan filtresi) ilgili satırın gerekçe sütununda tek tek yazılıdır.

## 6. Çekirdek problem testleri

Çekirdek problem (çakışmasız rezervasyon, SRS Bölüm 4) için 12 senaryo (CS) ve 15 test gereksinimi (T) vardır; hepsinin otomatik testi bulunur.

"Gerçekleşen" sütunu: 15.12.2026 kanıt koşusunda (JSON 413 test, MySQL 390 test, 0 başarısız) ilgili test geçti. Test adları dosyalardan `grep` ile teyit edilmiştir; ayrı ayrı test sonucu satırı kayda alınmadığı için sonuç paketin genel sonucundan okunur.

| Kod | Konu | Test Kodu | Nasıl Denendi | Beklenen | Gerçekleşen |
| --- | --- | --- | --- | --- | --- |
| T-01 / CS-02 / CS-03 | SRS 4.2'deki 8 durumlu çakışma tablosu, kısmi kesişme, arka arkaya aralık | `DateRangeTest::testSrsOverlapTable`, `ReservationRepositoryContractTest::testOverlapQueryUsesHalfOpenInterval`, `ParallelReservationTest::testT06PartialOverlapOneWinsBackToBackBothWin` | SRS tablosundaki aralık çiftleri `DateRange::overlaps` ve her iki depodaki çakışma sorgusuyla denenir | `<` ile yarı açık aralık: 09–11, 11–13, 10–11 çakışır; 08–10 ve 12–14 çakışmaz | Kanıt koşusunda geçti |
| T-02 | Tüm durum geçişleri (6x6 tablo) | `ReservationStateTest::testTransitionTable` | Her (kaynak, hedef) çifti durum makinesinde denenir | Yalnızca izinli geçişler kabul edilir | Kanıt koşusunda geçti |
| T-03 / CS-05 | Süresi dolmuş bekletme, görev çalışmadan yeni istek | `ReservationFlowTest::testT03LazyExpiryFreesNightsForNewRequest` | Saat ilerletilir, görev çalıştırılmadan aynı geceler için yeni istek gönderilir | Süresi dolan Beklemede kayıt engellemez; yeni istek başarılı | Kanıt koşusunda geçti |
| T-04 / CS-06 | Aynı idempotency anahtarıyla iki gönderim | `ReservationFlowTest::testT04SameIdempotencyKeyCreatesOneReservation` | Aynı anahtarla iki kez oluşturma | Tek rezervasyon, ikinci çağrı mevcut kaydı gösterir | Kanıt koşusunda geçti |
| T-05 / CS-01 | 50 paralel istek, aynı birim ve aralık | `ParallelReservationTest::testT05FiftyParallelRequestsCreateExactlyOneReservation` | 50 ayrı PHP süreci aynı birim ve aralık için başlatılır | Tam 1 başarı, 49 çakışma | Kanıt koşusunda geçti (JSON ve MySQL) |
| T-06 | Paralel kısmi kesişen ve arka arkaya istekler | `ParallelReservationTest::testT06PartialOverlapOneWinsBackToBackBothWin` | Kısmi kesişen ve arka arkaya aralıklar paralel gönderilir | Kesişende 1 kazanan; arka arkada ikisi de başarılı | Kanıt koşusunda geçti |
| T-07 / CS-12 | Gece yazılırken hata: tam geri alma | `ReservationFlowTest::testT07FailureWhileWritingNightsRollsBackEverything`, `MySqlConcurrencyTest::testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges` | Gece yazımı sırasında hata zorlanır | Rezervasyon, geceler ve kalemler geri alınır, yarım kayıt kalmaz | Kanıt koşusunda geçti |
| T-08 | Arama ve rezervasyon aynı kuralı kullanır | `ReservationFlowTest::testT08SearchAndReservationUseTheSameRule` | Aynı birim ve tarih için arama sonucu ile rezervasyon kararı karşılaştırılır | İkisi aynı sonucu verir | Kanıt koşusunda geçti |
| T-09 / CS-08 | Rezervasyonlu geceyi kapatma reddi | `ReservationFlowTest::testT09HostCannotCloseReservedNights` | İlan sahibi rezervasyonlu geceyi kapatmayı dener | İşlem reddedilir | Kanıt koşusunda geçti |
| T-10 | JSON deposunda iki süreçten eşzamanlı yazma | `ParallelReservationTest::testT10ConcurrentWritesDoNotCorruptStorage` | İki süreç 40'ar bildirim yazar | 80 kayıt, benzersiz kimlik, bozulma yok | Kanıt koşusunda geçti |
| T-11 | Tutarlılık denetimi: çift engelleyen kayıt yok | `LoggingAndAuditTest::testConsistencyAuditFindsADeliberateDoubleBooking`; örnek veri testleri | Bilerek çift rezervasyon yazılır, denetim çalıştırılır | Denetim çifti bulur; örnek veride bulgu yok | Kanıt koşusunda geçti |
| T-12 / T-13 | Fiyat matrisi, gecelik döküm ve yuvarlama | `PricingServiceTest` (`testAc23SeasonAndWeekendNightlyBreakdown`, `testAc24LongStayDiscountAndTax` dahil 8 test) | Sezon, hafta sonu, uzun konaklama, vergi kombinasyonları hesaplanır | AC-23 = 4.420,00 TL, AC-24 = 9.523,80 TL; döküm toplamı = toplam | Kanıt koşusunda geçti |
| T-14 | İade matrisi (üç politika, eşik öncesi ve sonrası) | `RefundServiceTest` (`testSrsExampleAmounts` dahil 6 test) | Her politika için eşik öncesi ve sonrası iade hesaplanır | BR-17 oranları; SRS örneği 4.761,90 TL iade | Kanıt koşusunda geçti |
| T-15 | Doluluk ve net gelir formülleri (BR-30) | `ReportServiceTest::testOccupancyAndNetRevenueMatchManualCalculation` | Rapor sonucu elle hesapla karşılaştırılır | Eşit | Kanıt koşusunda geçti |
| CS-04 | Fiyat ekranında beklerken başkası aynı geceleri alır | `ReservationFlowTest::testCs04StalePreviewIsRejectedAtConfirmation` | Önizleme sonrası başka rezervasyon araya girer (ardışık adım) | Onay aşamasında eski önizleme reddedilir | Kanıt koşusunda geçti |
| CS-07 | İptal sırasında başka müşteri aynı geceleri ister | `ParallelReservationTest::testCs07CancellationRacingWithNewRequestsNeverDoubleBooks` | 1 iptal + 10 yeni istek paralel | En çok 1 kazanan, çift rezervasyon yok | Kanıt koşusunda geçti |
| CS-09 | Simüle ödeme başarısız | `ReservationFlowTest::testCs09FailedPaymentKeepsPendingThenRetryConfirms` | Ödeme başarısız, sonra yeniden denenir | Başarısızken Beklemede kalır; tekrarda onaylanır | Kanıt koşusunda geçti |
| CS-10 | Onaylı modda 24 saat sonrası onay | `ReservationFlowTest::testCs10HostCannotApproveAfter24Hours` | 24 saat sonra onay denenir | Onay reddedilir | Kanıt koşusunda geçti |
| CS-11 | Yönetici ilanı kaldırırken rezervasyon | `ReservationFlowTest::testCs11AdminRemovalCancelsFutureReservationsWithFullRefund` | Yönetici ilanı kaldırır (ardışık adım) | Gelecek rezervasyonlar iptal, %100 iade | Kanıt koşusunda geçti |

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

### 7.1 MySQL yarış senaryoları (`tests/Integration/MySql/MySqlConcurrencyTest.php`)

İki ayrı PDO bağlantısıyla gerçek eşzamanlılık sınanır; tek süreçte çalıştığı için "yarış" açık (commit edilmemiş) işlem ve sıralı COMMIT ile belirlenimli kurulur. Yalnızca MySQL kipinde koşar (JSON'da atlanır). "Gerçekleşen": 15.12.2026 MySQL kanıt koşusunda (390 test, 0 başarısız) geçti.

| Senaryo | Test | Beklenen | Gerçekleşen |
| --- | --- | --- | --- |
| Eski beklenen durumla koşullu UPDATE (VT-07) | `testUpdateStatusIfWithStaleExpectedStatusReturnsFalseAndLeavesRowUntouched` | `false` döner, satır ve ek alanlar değişmez, ham `rowCount` 0 | Geçti |
| Aynı durumdan iki ardışık geçiş (VT-07) | `testOnlyOneOfTwoSequentialTransitionsFromSameStateSucceeds` | Yalnızca biri başarılı | Geçti |
| Commit edilmemiş yazar ikinci yazarı bekletir (VT-07/VT-08) | `testUncommittedWriterBlocksSecondWriterThenSecondGetsZeroAffectedRows` | COMMIT sonrası ikinci yazan koşulu tutturamaz, 0 satır etkilenir | Geçti |
| İlan sahibi onayı ile müşteri iptali yarışı | `testHostApprovalVersusCustomerCancellationOnlyOneWins` | Yalnızca biri kazanır; durum iptal, geceler serbest, tek iptal geçişi | Geçti |
| Gece yazarken UNIQUE ihlali (VT-08) | `testUniqueViolationDuringNightWriteRollsBackReservationNightsAndCharges` | Rezervasyon, geceler ve kalemler geri alınır | Geçti |
| İstisna sonrası bağlantı | `testConnectionIsReadyForNewTransactionAfterExceptionInsideTransaction` | Bağlantı yeni işleme hazırdır | Geçti |
| Birim satır kilidi (VT-08) | `testSecondConnectionWaitsOnSameUnitLockButNotOnAnotherUnitAndGetsLockAfterCommit` | Aynı birimde bekler, zaman aşımında `BusyException`; farklı birimde beklemez; COMMIT sonrası kilidi alır | Geçti |
| Tembel süre dolumu kilit altında | `testLazyExpiryUnderUnitLockExpiresStaleHoldAndFreesNightsForNewBooking` | Bayat bekletme süresi dolar, geceler yeni rezervasyon için serbest kalır | Geçti |
| Oturum ayarları | `testSessionUsesReadCommittedAndFiveSecondLockWaitTimeout` | READ COMMITTED ve `innodb_lock_wait_timeout = 5` | Geçti |

## 8. Kural bozma deneyi

`php bin/kural-boz.php`, çekirdek bir kuralı kaynak kodda geçici olarak bozar, testleri çalıştırır, kırılanları kaydeder ve dosyayı geri yükler. Geri yüklendikten sonra 407 test geçti (15.12 son koşusu; kural bozma koşusu CSV/çerez değişikliklerinden sonra yapıldı); `git status` farkı yalnızca [kural-bozma-deneyi.md](kural-bozma-deneyi.md). Sonuç: **7/7 deney yakalandı**.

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

Ölçüm: `XDEBUG_MODE=coverage`, eşzamanlılık grubu hariç (352 test, 74 atlandı, JSON kipi). Bu ölçüm 413 testlik kanıt koşusunda yeniden yapılmadı; aşağıdaki sayılar önceki ölçümdendir. Toplam satır kapsamı %79,25 (4181/5276); hedef yalnızca çekirdek servisler içindir.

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
| PHPStan seviye 6 | `composer analiz` | 309 dosya, `[OK] No errors` |
| PHPCS PSR-12 | `composer stil` | 309 dosya, 0 hata |
| Mimari testler | `tests/Unit/ArchitectureTest.php` | Controller depoya doğrudan erişmez, servis yalnızca depo arayüzünü bilir, PDO yalnızca `src/Repository/MySql` içinde, her arayüzün hem Json hem MySql uygulaması var, framework yok, görünümler yalnızca verilen veriyi çizer (6 test, NFR-08) |

## 11. Çapraz Testler, Bulunan Hatalar ve Düzeltmeler

Bu bölüm, otomatik paketin dışında ve ona ek olarak yapılan çapraz denemeleri ve bunlardan çıkan hata kayıtlarını (H-05…H-18) toplar. Özet:

| Çapraz deneme | Tarih | Bulunan hatalar | Nerede |
| --- | --- | --- | --- |
| JSON ↔ MySQL aynı paket iki depoda koşar (MySQL 15.12 ölçümü: 387 test; sonradan 3 test eklendi; JSON 75, MySQL 2 atlanan) | 15.12.2026 | Bu koşuda kaynak kodda hata çıkmadı | Bölüm 1, 4 |
| Otomatik form taraması (7332 + 1351 istek, 23 yetki denemesi) | 13.11 | H-05…H-10 | 11.2 |
| Chrome ile elle tarayıcı QA (6 akış) | 07.12 | H-15…H-18 | 11.1 |
| Örnek veri saat bağımlılığı | 15.12 | H-11 | 11.3 |
| Güvenlik eksikleri (Host başlığı, hız sınırı, günlük) | 15.12 | H-12, H-13, H-14 | Bölüm 12 |
| Sıfırdan kurulum ve canlı ayağa kaldırma | 15.12 | Hata çıkmadı | 11.4 |

Eleştirmen (ayrı gözden geçirme) grubunun bu raporun kapsamındaki durumu hakkında kanıt dosyasında ve bu raporun önceki metninde kayıt yoktur; bu nedenle burada bir sonuç yazılmamıştır.

### 11.1 Tarayıcı testi (H-15…H-18)

[tarayici-test-raporu.md](tarayici-test-raporu.md) (07.12.2026, Chrome DevTools, yerel PHP sunucusu): 6 akış tamamlandı (misafir, müşteri, parola sıfırlama ve posta kutusu, ilan sahibi, yönetici, 375 px mobil). 4 bulgu çıktı: takvim yenilemede `&amp;` çift kaçış (yüksek, H-15), eksik `favicon.ico` 404 (H-16), canlı aramada özet metninin güncellenmemesi (H-17), `/profil` parola formu uyarısı (H-18). Dördü de düzeltilip Chrome'da yeniden doğrulandı. Not: rapordaki "255 test" sayısı o günün (07.12) kalite kapısı çıktısıdır; güncel sayı bu raporun Bölüm 1'idir.

### 11.2 13.11 otomatik form taraması (H-05…H-10)

[hata-kayitlari.md](hata-kayitlari.md) kaynak cümlesi: "13.11 denetiminde uygulama, gerçek veriye dokunmadan geçici bir veri klasörüyle çalıştırıldı. Dört rolle (misafir, müşteri, ilan sahibi, yönetici) her sayfa geçersiz tarih, sayı, dizi ve uzun metinle istendi (7332 istek), her form tuhaf alan değerleriyle gönderildi (1351 istek). Başka kullanıcının ilanını, odasını, fiyat kuralını, takvimini ve rezervasyonunu değiştirme denemelerinin (23 deneme) hepsi 403 ile reddedildi; veri dosyaları değişmedi."

Bu tarama otomatik pakete dahil değildir; bulduğu hatalar (H-05…H-10) için regresyon testleri pakete eklenmiştir (tablo 11.3).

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
| H-12 | Sıfırlama bağlantısı `Host` başlığından kuruluyordu | `PasswordResetWebTest::testForgedHostHeaderDoesNotPoisonTheResetLink` |
| H-13 | Giriş dışındaki uç noktalarda hız sınırı yoktu | `RateLimitTest` (16 test), `SettingsTest::testRateLimitSettingsComeFromConfig` |
| H-14 | Günlük döndürme ve hata uyarısı yoktu | `LogRotationAndAlertTest` (7 test), `SettingsTest::testLogRotationAndAlertSettingsComeFromConfig` |

H-15…H-18 (07.12 Chrome QA) tarayıcıda bulunup düzeltilmiş ve yeniden doğrulanmıştır; bu hatalar için yukarıdaki tabloda otomatik test adı verilmemiştir. Bir sonraki hata numarası H-19'dur.

### 11.4 Sıfırdan kurulum ve canlı ayağa kaldırma (kanıt dosyası bölüm 6)

15.12.2026'da boş bir MySQL'e sıfırdan kurulum yapıldı ve uygulama canlı açıldı (`storage/logs/kanit-ozet.txt`):

| Kontrol | Sonuç |
| --- | --- |
| Tablo sayısı | 21 (= 20 ER tablosu + `schema_migrations`) |
| SQL nesneleri | 3 görünüm, 1 yordam, 3 tetikleyici, 1 olay |
| Veri sayıları | users = 655, properties = 88, reservations = 27749 |
| `composer migrate` (kontrol) | "Şema güncel; uygulanacak migration yok." |
| `migrate:fresh` | 001…006 migration'ların altısı da uygulandı |
| Canlı GET yanıtları | `/` 200, `/ara?konum=Antalya` 200, `/ilan/1` 200, `/giris` 200; eksik/geçersiz parametreli `/api/musaitlik?...` 422 (yanıt kodu kanıt dosyasında kayıtlı; nedeni orada açıklanmamıştır) |
| Güvenlik başlıkları | `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin` |
| Satır sonu | `CR_sayisi = 0` (CRLF yok) |
| Mevcut `evotel` veritabanı | kanıt dosyasında `evotel_saglam=24` yazıyor; bu değerin anlamı dosyada açıklanmamıştır |

Ayrıntılar (belirti, yeniden üretme, kök neden, düzeltme, PR): [hata-kayitlari.md](hata-kayitlari.md). Aynı dosyadaki "Önceki incelemelerde bulunan hatalar" tablosunda (09–12.11) ayrıca 9 kayıt vardır; biri, kural bozma deneyinin depo sözleşme testinin eksik olduğunu göstermesidir ve o test sonradan eklenmiştir.

### 11.5 Proje geneli tutarlılık denetimi (15.12.2026)

10 boyutlu tarama (Haiku bulucu ajanlar + çürütücü doğrulama) bulguları ve düzeltmeleri:

- Container'daki SQL `MySqlDatabase::hasRows`'a taşındı (SQL yalnızca `src/Repository/MySql/` içinde kalır).
- Service katmanındaki dosya G/Ç'si `App\Support\FileStore`'a taşındı; `ArchitectureTest`'e iki yeni kural testi eklendi (JSON 390 test, MySQL yeniden koşulacak).
- Koda gömülü sayılar `config/app.php`'ye taşındı: `max_days_ahead` kullanımı, `alternative_search_days`, `photo_max_per_property`, `fiyat_*` doğrulama sınırları, `DemoSeeder` bekletme süreleri.
- İade oranları bilinçli olarak Strategy sınıflarında bırakıldı (`php bin/kural-boz.php` `iade-orani` deneyi bu metni arar; BR-17).

## 12. Yeni özelliklerin testleri

### FR-47 Gelişmiş yönetici analizleri

Şehir performansı (RANK), aylık trend (LAG), ilan bazında iptal/ret/süresi dolan oranı, en çok harcayan müşteriler (NTILE).

| Test sınıfı | Ne sınar |
| --- | --- |
| `AnalyticsRepositoryTest` | Eşit gelirli şehirlerde RANK (Artvin/Ordu sıra 3), boş ayların 0 olması, ilk ayın LAG değerinin null olması, en az rezervasyon eşiği, NTILE çeyrekleri ve çeyreğin LIMIT'ten önce hesaplanması, şehir net gelir toplamının rapor toplamına eşitliği |
| `AnalyticsServiceTest` | Değişimin baz puan olarak yuvarlanması (+%50 = 5000), önceki ay 0 ise tanımsız, iptal oranı sıralaması, dönem doğrulaması (geçersiz dönem, 2 yıldan uzun dönem), müşteri sınırının depoya iletilmesi; `InMemoryAnalyticsRepository` ile |
| `AnalyticsWebTest` | Yönetici sayfasında dört analiz bölümü, `@evotel.test` e-postasının görünmemesi, müşteri ve ilan sahibi için 403 |
| `MySqlAnalyticsTest` (yalnızca MySQL) | JSON ve MySQL depolarının üç dönemde aynı sonucu vermesi; `database/sorgular/analiz-*.sql` dosyalarının depo sorgularıyla aynı satırları vermesi; JOIN, GROUP BY, pencere fonksiyonu ve EXPLAIN'de indeks kullanımı |

`AnalyticsService` satır kapsamı %100'dür (39/39). Eşikler `config/app.php` içindeki `analiz_*` ayarlarından gelir; ayarların `config/app.php` üzerinden okunması `SettingsTest::testAnalysisAndSeedSettingsComeFromConfig` ile sınanır (`#[Group('FR-47')]`); `AnalyticsServiceTest` ayrıca değerlerin depoya iletildiğini sınar. İzlenebilirlik tablosunda FR-47 için 22 testten 19'u JSON kipinde koşar (3'ü MySQL'e özgü).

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

### Güvenlik eksiklerinin kapatılması (`docs/guvenlik.md` #23, #29, #48; NFR-15, NFR-10, FR-04)

15.12.2026'da üç güvenlik eksiği kodda kapatıldı (H-12, H-13, H-14). Bu bölümün testleri sınıf düzeyinde `#[Group('NFR-15')]` (`RateLimitTest`), `#[Group('NFR-10')]` (`LogRotationAndAlertTest`) ve `#[Group('FR-04')]` (`PasswordResetWebTest`) ile bağlıdır. Bölüm 1'deki MySQL sayıları (387 test, 15.12 ölçümü) bu üç düzeltmeyi de içeren son kanıt koşusundandır. Geliştiricilerin kanıt koşusundan önce bildirdiği ara JSON koşusu: `vendor/bin/phpunit --exclude-group eszamanlilik` → 373 test, 1889 doğrulama, 75 atlandı (MySQL grupları), hata yok; `composer stil` 299/299, 0 hata. `composer test:mysql` ve `eszamanlilik` grubu bu değişiklikte koşulmadı. PHPStan'da `FileRateLimitStore` kaynaklı iki hata bildirildi, sonra düzeltildi ve `composer analiz` çıkış kodu 0 verdi.

| Test | Ne sınar |
| --- | --- |
| `PasswordResetWebTest::testForgedHostHeaderDoesNotPoisonTheResetLink` | Sahte `HTTP_HOST` ile `POST /parola-sifirla`: ileti sayfasında saldırgan alan adı yok, bağlantı `app_url` ile başlar (`http://localhost:8000/parola-sifirla/<64 hex>`) |
| `RateLimitTest` (16 test) | Sınır aşımında 429 ve `Retry-After`; pencere sonunda yeniden izin (899. sn engelli, 900. sn izinli, `FrozenClock`); farklı IP ve farklı kovaların bağımsızlığı; `/kayit`, `/parola-sifirla`, `/rezervasyon` POST'larının sınırlanması, GET'in sınırlanmaması; `/api/` altında sınırsız yolun sayılmaması (429 JSON dalı bugün tetiklenmez, yalnızca kodla doğrulanır); sahte `X-Forwarded-For` yok sayılır; depoda ham IP ve tuzsuz SHA-256 yok (HMAC, `tuz.key`); IPv6 /64 tek sayaç; kova kayıt tavanı ve atomik yazım; `purge()`; süresi dolan sayaçların temizlenmesi; tanımsız kovanın sınırsız olması |
| `LogRotationAndAlertTest` (7 test) | Başarısız döndürmede zincir kaydırılmaz; boyuta göre döndürme ve en eski dosyanın silinmesi; eşik altında döndürme yok; eşik aşımında yalnızca etkin yöneticilere tek bildirim (kişisel veri yok); eşikte ve altında bildirim yok; aynı pencerede tekrar yok, pencere geçince yeni bildirim; pencere dışındaki hatalar sayılmaz |
| `SettingsTest::testRateLimitSettingsComeFromConfig`, `::testLogRotationAndAlertSettingsComeFromConfig` | Yeni ayarların `config/app.php` ve `Settings` üzerinden okunması |

### Oturum çerezi, Composer'sız çalışma, örnek veri parçaları, CSV takvim içe aktarma (15.12.2026)

Bu değişikliğin JSON kipi doğrulaması: `composer test` 413 test / 3030 doğrulama (75 atlandı), `composer analiz` 309 dosya 0 hata, `composer stil` 309 dosya 0 hata, `php bin/kural-boz.php` 7/7. MySQL bu değişiklikten sonra koşulmadı.

| Test | Ne sınar |
| --- | --- |
| `SessionCookieTest` (3 test, NFR-14/NFR-15) | Çerez bayrakları (HttpOnly, SameSite, path, `use_strict_mode`, `use_only_cookies`), SameSite'ın constructor'dan gelmesi, başlıklar gönderilmişse oturum başlatmanın hata vermemesi |
| `SettingsTest` (genişletildi) | `session_samesite` (yalnızca Lax/Strict, aksi Lax) ve `csv_max_rows`, `csv_max_bytes`, `csv_max_errors` ayarlarının `config/app.php`'den gelmesi |
| `ComposerlessAutoloadTest` (2 test, NFR-14) | `vendor/` olmadan alt süreçte tüm `src` sınıfları ve `e()` yüklenir; `composer.json` `autoload.files` girdileri `src/autoload.php` içinde de var |
| `SampleDataSplitTest` (2 test) | Her parça ≤ sınır, başlık/kapanış ve LF; parçaların toplam INSERT/satır ve tablo başına satır sayısı `ornek-veri.sql` ile aynı (parçalar gerçek MySQL'e yüklenmedi) |
| `CalendarCsvImportTest` (11 test, FR-22) | Geçerli CSV yazar/günceller; BOM, noktalı virgül, `1.234,50`; tek hatalı satırda hiçbir şey yazılmaz ve satır numaraları bildirilir; takvim kuralı reddedince önceki satırlar geri alınır; başkasının/olmayan birim aynı ileti; geçmiş tarih, 365 gün üstü, ≤ 0 fiyat; dosyada tekrarlanan birim+tarih; satır sınırı, başlık, boş dosya; gösterilen hata sınırı; yanlış uzantı/boş/büyük dosya; örnek satırlar sahibin gerçek birimleri |
| `CalendarCsvWebTest` (5 test, FR-22) | CSRF'siz POST 419; müşteri 403; başarılı yükleme PRG + flash; hatalı dosya 422, satır hataları ve kaçışlama; örnek CSV indirme |

Sınırlamalar: her CSV satırı ayrı denetim kaydı yazar (1000 satıra kadar); CSV içe aktarma MySQL kipinde koşulmadı.

Sınırlamalar: `app_url` için ayrı bir `Settings` testi yoktur (varsayılan değer `PasswordResetWebTest` üzerinden dolaylı sınanır); `Host` düzeltmesinin ve günlük düzeltmesinin geri alınınca kırılıp kırılmadığı denenmedi; hız sınırında geliştirici `Kernel`'deki `hit` çağrısını devre dışı bırakınca 6 testin kırıldığını bildirdi (bu raporu yazan tarafından yeniden çalıştırılmadı).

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

## 14. Bilinen Eksikler ve Sınırlamalar

**Atlanan testler ve nedenleri**

- JSON kipinde 75 test atlanır: MySQL'e özgü testler (`tests/Integration/MySql/` içinde `MigratorSplitTest` dışındakiler, `MySqlStorageTest`, `SyntheticDataSeederTest` içindeki MySQL kipi testleri). Neden: sentetik veri ve MySQL nesneleri yalnızca MySQL'de vardır (kullanıcı kararı: JSON deposuna sentetik veri eklenmez). Çözüm: `composer test:mysql`.
- MySQL kipinde 2 test atlanır (kesin liste Bölüm 4): JSON deposuna özgü `SyntheticDataSeederTest::testJsonSeedLoadsOnlyTheHandMadeDemoData` ve yavaş test `SampleDataDumpEquivalenceTest::testDumpImportGivesTheSameDataAsMigrateFresh`. `SettingsTest` içindeki bir test de `EVOTEL_STORAGE` ortam değişkeni tanımlıysa atlanabilir.
- Eşzamanlılık grubu (6 test) kapsam ve kural bozma koşularında bilinçli olarak hariçtir; `composer test` ve `composer test:mysql` bunları çalıştırır.

**Ölçülmeyenler / otomatik sınanmayanlar**

- NFR-07 ve AC-10 (çoklu tarayıcı uyumu): yalnızca Chrome'da elle denendi.
- NFR-12: etiket ve `onchange` denetimi otomatiktir; 4,5:1 kontrast ve klavye gezintisi elle denetime bağlıdır (Lighthouse/axe çalıştırılmadı).
- NFR-13: kilit ayarları sınanır; rezervasyon oluşturmada p95 < 2 sn başarım ölçümü yapılmadı. NFR-01 arama başarımı yerel makinede ölçen bir testtir (`eszamanlilik` grubu), makineye bağlıdır.
- NFR-15: girişte `session_regenerate_id` ve çerez bayrakları için otomatik test yoktur (kod incelemesi). NFR-14: tüm SQL ifadelerinin hazırlanmış olması otomatik doğrulanmaz; yalnızca SQL'in `src/Repository/MySql` ile sınırlı olduğu denetlenir.
- CS-04, CS-06, CS-08, CS-11: gerçek eşzamanlı yarış değil, ardışık adımlarla kurulmuş senaryolardır. CS-12'de gerçek sunucu kesilmesi değil enjekte edilmiş hata kullanılır.
- 3NF'nin kendisi otomatik sınanmaz; ER ile veritabanı uyumu (`MySqlSchemaErTest`) sınanır, normalizasyon gerekçesi `docs/tasarim.md` Bölüm 3'tedir.
- Kapsam yalnızca JSON kipinde ölçüldü; proje toplamı %79,25'tir (hedef çekirdek servisler içindir).
- NFR-21 uygunluk ölçütü (4): ödeme durumu `beklemede` örnek veride bilinçli olarak yoktur (simüle ödeme eşzamanlı sonuçlanır, uygulama bu durumu hiç oluşturmaz; ENUM değeri gerçek sağlayıcı için ayrılmıştır). Diğer durum/tür değerleri ve `ornek-veri.sql` eşdeğerliği `SampleDataDumpEquivalenceTest` ile sınanır; bu test yavaştır (yaklaşık 4 dk) ve yalnızca `composer test:mysql:yavas` ile koşar, normal koşularda atlanır.
- UC-06…UC-11 için izlenebilirlik tablosunda doğrudan test yoktur (UC kapsamı 5/11); ilgili FR/AC kodları ayrı ayrı testlidir.
- Klasör bazında test sayıları (Bölüm 4) son koşuda yeniden listelenmedi; satır kapsamı (Bölüm 9) önceki ölçümdür.

**Performans notu (006)**

[veritabani.md](veritabani.md) bölüm 8.6: `006_analiz_indeksleri.sql` ile eklenen `ix_reservations_checkin`, yaklaşık 27,7 bin rezervasyonlu veride müşteri segmenti ve iptal/ret oranı sorgularının taradığı satırı 26.863'ten 726'ya indirir (süre 97 → 89 ms ve 10 → 3 ms). 006'nın ilk halinde aylık trend sorgusu yavaşlıyordu (138 → 213 ms, 12 ayrı aralık denetimi). Sorgu sonradan tek aralık taramasıyla yeniden yazıldı; 15.12.2026 sıfırdan kurulumda yeni EXPLAIN: `type=range`, `key=ix_reservations_checkin`, rows 13.824, `Using where; Using index; Using temporary`; süre 5 çalıştırmanın medyanı **147,3 ms** (126,8 / 128,2 / 147,3 / 148,2 / 153,1). Sorun bu ölçümle giderilmiş sayılır. Ölçüm tek makinede yapılmıştır ve otomatik teste bağlı değildir.

**Belge notu**

[izlenebilirlik.md](izlenebilirlik.md) başlığındaki "SRS v2.3" ifadesi üretecin sabit metniydi; üreteç (`bin/izlenebilirlik.php`) düzeltildi ve dosya yeniden üretildi, başlık artık "SRS v2.4" der. Testi olmayan kodların (NFR-07, AC-10) "Neden bu testler?" sütununda artık nedeni yazar.
