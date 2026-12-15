# Süreç Raporu · Aşama 2 ve Aşama 3 (Final)

Proje 12 · EvOtel · Otel / Kiralık Ev Rezervasyon Sistemi · Gümüşhane Üniversitesi, PHP Programlama
Ekip: Kaan Şahin (proje yöneticisi), Utku Camuzcu (mimar), İrem Ablak (veritabanı ve test), Onur Akbalık (arayüz ve dokümantasyon)
Rapor tarihi: 15.12.2026
Tamamlayıcı teknik teslim belgesi: [asama2-teslim-dokumani.md](asama2-teslim-dokumani.md) (plan–dosya/fonksiyon eşlemesi, use case haritası, arayüzler, 10 analiz sonucu, 29 test dosyası haritası ve yapay zekâ düzeltmeleri) · Tarayıcı QA raporu: [tarayici-test-raporu.md](tarayici-test-raporu.md)

> Not: Aşama 2'nin ilk 20 commit'lik katmanlı aktarımı 11.11.2026 tarihinde ekip deposuna (`utkucamuzcu07/ev-otel-rezervasyon`) PR #36, #37, #39 ve #40 ile birleştirilmiştir. 11.11 sonrası yapılan Aşama 2 güncelleme/hata düzeltmeleri ile Aşama 3 PDO + MySQL katmanını içeren 20 commit'lik tam senkronizasyon paketleri ve eleştirmen grubun GitHub Issue numaraları tamamlandıkça Bölüm 7 ve Bölüm 8'deki tablolara işlenir.

## 1. Proje ne yapıyor, çekirdek problem ne?

EvOtel, otel odası ve kiralık ev rezervasyonu için bir web uygulamasıdır. İlan sahibi ilan ve oda (birim) açar, fiyat kurallarını ve takvimi yönetir; misafir tarih aralığına göre müsait yerleri arar, gecelik fiyat dökümünü görüp rezervasyon yapar ve iptal eder; yönetici kullanıcıları, ilanları ve şikâyetleri yönetir, doluluk ve gelir raporunu görür. Aşama 2'de veriler `storage/data` altındaki JSON dosyalarındadır; veritabanı yoktur.

Aşama 3'te (15.12.2026) varsayılan veri deposu MySQL oldu: PDO hazırlanmış ifadeleriyle yazılmış 3NF şema (ER diyagramına uygun 20 tablo), görünüm, yordam, tetikleyici ve yönetici analiz sorguları eklendi. Rezervasyon oluşturma tek transaction içinde birim satır kilidiyle (`SELECT ... FOR UPDATE`) yapılır; sıfırdan kurulum (`composer migrate:fresh`) ve örnek veri doğrulandı; JSON deposu `EVOTEL_STORAGE=json` ile hâlâ seçilebilir.

Çekirdek problem dört parçadır:

1. **Tarih aralığı çakışması:** aralık yarı açıktır, [giriş, çıkış). 10'unda çıkan misafirin yerine aynı gün başka misafir girebilir (BR-11, BR-13).
2. **Çift rezervasyonun önlenmesi:** aynı anda gelen iki istekten yalnızca biri aynı geceleri alabilir (SRS 4.5).
3. **Sezonluk dinamik fiyat:** gece bazında fiyat hesaplanır; takvim istisnası, sezon, hafta sonu (Cuma ve Cumartesi geceleri) ve uzun konaklama indirimi uygulanır (BR-23 – BR-26).
4. **İptal politikası ve iade hesabı:** Esnek, Orta ve Katı politikalar vardır; iade oranı girişe kalan güne göre belirlenir (BR-17, BR-27 – BR-29).

## 2. Aşama 2 boyunca yapılan işler

Tablodaki bilgiler git geçmişinden alındı. Aşama 2 kodu, Kaan Şahin tarafından Claude Code ile kendi deposunda (`Kayazilim/ev-otel-rezervasyon`; özel depo, ekip üyeleri davetle erişir) PR'larla geliştirildi. Ardından katmanlara bölünüp ekip deposuna (`utkucamuzcu07/ev-otel-rezervasyon`) yüklendi: her üye kendi katmanını kendi hesabıyla ve incelemeli bir PR ile yükledi. Yapay zekâ kullanımı [ai-gunlugu.md](ai-gunlugu.md) dosyasında kayıtlıdır.

| Hafta | Yapılan iş | Kim | Kanıt |
| --- | --- | --- | --- |
| 13–19 Ekim (Aşama 1) | SRS ve tasarım belgeleri, sayfa haritası, ilişki açıklamaları, yapay zekâ günlüğü şablonu | Onur (9 commit), Utku (8), Kaan (5), İrem (3) | Ekip deposu, PR #14 – #31 |
| 20–26 Ekim | SRS'nin depoya eklenmesi, tasarım belgesinin güncellenmesi | Onur | Ekip deposu, PR #34, #35 |
| 3–9 Kasım | Belge düzeltmeleri | İrem | Ekip deposu, PR #32 |
| 3–9 Kasım | JSON prototipi (çekirdek servisler, JSON deposu, arayüz, testler); ders standartlarına uyum; parola sıfırlama; arayüz ve örnek veri; çizim fotoğraflarının kapatılması; bildirim aralığı | Kaan (Claude Code ile) | Kaan'ın deposu, PR #1, #78, #79, #81, #83, #84, #85 |
| 10–11 Kasım | Aşama 2 denetimi (oturum zaman aşımı, form doğrulamaları, erişilebilirlik) ve ilk 20 commit'in ekip deposuna katmanlı aktarımı: Utku 4 (altyapı), Onur 4 (model ve depo), İrem 4 (servisler), Kaan 8 (controller, görünüm, örnek veri, belgeler) | Dört üye | Kaan'ın deposu PR #86; ekip deposu PR #36, #37, #39, #40 (11.11.2026) |
| 12–14 Kasım | Ödev metnine uyum (form değerlerinin korunması, JSON ile kısmi yenileme, sahte depolu testler, kural bozma deneyi, belgeler); hata kayıtları (H-01–H-10) ve 60 dk oturum sayacı; Airbnb/Booking tarzı modern arayüz yenilemesi (tasarım belirteçleri Lovable'dan, kod Bootstrap ile) | Kaan (Claude Code ve Lovable ile) | Kaan'ın deposu, PR #87, #88, #89, #90, #91 |
| 16–19 Kasım | Son denetim: fiyat, fotoğraf, onay, rapor ve yönetim formlarında girilen değer/alan hatası korunması; görünümlerde saat çağrılarının `ClockInterface`'e bağlanması; canlı arama parçalarında (`searchFragment`, `toggleFavorite`, `usersFragment`) `donus` adresi düzeltmesi (`testLiveSearchFragmentsKeepPageReturnUrls`); Bootstrap 5.3.3'ün yerel/internetsiz hâle getirilmesi (`public/assets/bootstrap.min.css`, `bootstrap.bundle.min.js`) ve CDN/Google Fonts bağlantılarının kaldırılması; 11.11 sonrası 85 dosyalık farkın Utku–Onur–Kaan arasında 3 eşit güncelleme paketine (9 commit) bölünmesi | Kaan (paket hazırlığı), Utku, Onur | Kaan'ın deposu (`d27a27e`); `paylasim/guncelleme/` paketleri (Bölüm 8) |
| 22 Kasım | Kapsamlı Aşama 2 teknik teslim dokümanının hazırlanması ve süreç raporu/günlük tutarlılık denetimi | Kaan | [asama2-teslim-dokumani.md](asama2-teslim-dokumani.md), [surec-raporu.md](surec-raporu.md) |
| 7–11 Aralık | Google Chrome üzerinden uçtan uca tarayıcı QA testi (6/6 akış), bulunan 4 hatanın (takvim `&amp;` kaçışı, `favicon.ico` 404, canlı arama özet senkronizasyonu, `/profil` erişilebilirlik) düzeltilmesi ve yeniden doğrulanması; ekip deposuna (`utkucamuzcu07/ev-otel-rezervasyon`) 11.11 sonrası + Aşama 3 PDO/MySQL tam senkronizasyonunun **4/10 (Kaan: 8) + 2/10 (Utku: 4, İrem: 4, Onur: 4)** oranında 20 commit olarak paketlenmesi | Dört üye | [tarayici-test-raporu.md](tarayici-test-raporu.md), `WebTest`, `paylasim/final-20-commit/` (Bölüm 8.2) |

## 3. Tasarım ve uygulama kararları

| Karar | Değerlendirilen alternatif | Gerekçe |
| --- | --- | --- |
| **Çift rezervasyona üç katmanlı güvence:** servis kuralı (`BookingConflictService`) + işlem içinde birim kilidi + gece tablosunda `UNIQUE(birim, gece)` | Yalnızca "önce kontrol et, sonra kaydet" | İki istek aynı anda kontrolü geçip ikisi de kaydedebilir (yarış durumu). Kilit istekleri sıraya sokar; benzersizlik kısıtı da kod hatasına karşı son savunmadır. 50 gerçek paralel süreçle sınandı (T-05: tam 1 başarı). |
| **JSON deposunda yazma:** tek dışlayıcı dosya kilidi (`flock`) altında işlem; veri önce geçici dosyaya yazılıp sonra asıl dosyanın yerine konur | `file_put_contents` ile doğrudan yazma; SQLite | Doğrudan yazmada aynı anda yazan iki süreç dosyayı bozabilir; sunucu yazarken kesilirse dosya yarım kalır. Ödev MySQL ve SQLite'a izin vermez. |
| **Repository deseni:** servisler yalnızca arayüzü bilir; depo seçimi tek yerde (`Container::repository`) | Servislerin dosyaları doğrudan okuması | Aşama 3'te yalnızca depo sınıfları eklenir, servisler değişmez. Testlerde bellekteki sahte depo kullanılabilir. |
| **Kısmi yenilemede iki biçim:** takvim, gelen rezervasyonlar ve bildirim sayısı ders kalıbıyla (HTML parça); rezervasyon durumu JSON ile | Hepsini HTML parça yapmak; hepsini JSON yapmak | Ders kalıbı HTML parçayı, ödev metni JSON'u istiyor. Rezervasyon durumu seçildi, çünkü bekletme süresi çekirdek problemin parçasıdır. Süre sunucuda hesaplanır, tarayıcı yalnızca gösterir. |
| **Satır içi formlarda hata:** PRG korunur; girilen değer ve hata oturumda bir kez saklanıp formun bulunduğu sayfaya dönülür | Hata sayfasını `422` ile yeniden çizmek | Yönetici listelerinde onlarca satır içi form vardır; yeniden çizimde filtre ve sayfa kaybolur. Yönlendirme sayesinde sayfa yenilense de işlem tekrarlanmaz. |
| **Tamamen yerel (internetsiz) arayüz varlıkları:** Bootstrap 5.3.3 CSS/JS dosyalarının `public/assets/` içine alınması, CDN ve Google Fonts bağlantılarının kaldırılması | Bootstrap ve yazı tiplerini CDN üzerinden yüklemek | İnternetsiz sunum veya laboratuvar ortamında arayüzün stilsiz kalma riskini tamamen ortadan kaldırır (`WebTest::testHomePageListsSeededProperties` ile otomatik denetlenir). |

## 4. Yapay zekâ günlüğünden üç örnek

1. **Yapay zekânın yanıldığı örnek (kural ihlali):** "İlanların resimleri olsun" isteği üzerine yapay zekâ, örnek veriye PHP GD ile çizilmiş 36 fotoğraf ekledi. Bu, ders kuralına ("Resim, ikon veya çizim dosyası hazırlanmaz") aykırıydı ve yapay zekâ çelişkiyi söylemedi. 09.11'deki kural denetiminde fark edildi. Önce kapatıldı (PR #84), sonra kod depodan silindi (PR #86).
2. **Yapay zekânın yazdığı koddaki hata:** 5 saniyede bir yenilenen bölümler oturumun son işlem zamanını her seferinde ilerletiyordu; bu yüzden (ilk hâlinde 30 dk, PR #90 sonrası 60 dk olan) oturum zaman aşımı hiç çalışmıyordu. Kod incelemesinde fark edildi. Zaman aşımı geçici sunucuda 1 dakikaya indirilip tarayıcıda denendi; düzeltildi ve testi yazıldı. 12.11'de aynı hata yeni JSON ucunda tekrarlandı, gözden geçirmede yakalandı.
3. **Testlerin yetersiz kaldığı örnek:** Çekirdek birim testleri bellekteki sahte depoya taşındığında, JSON deposunun yarı açık aralık sorgusunu ve koşullu güncellemesini sınayan test kalmadı. `bin/kural-boz.php` deneyinde kural bozulunca 0 test kırıldı. Aynı testleri hem JSON deposunda hem sahte depoda çalıştıran sözleşme testi eklendi; deney yeniden çalıştırıldığında 7 kuralın 7'si yakalandı.

*(Tüm kayıtlar ve reddedilen yapay zekâ önerileri için: [ai-gunlugu.md](ai-gunlugu.md) ve [asama2-teslim-dokumani.md Bölüm 6](asama2-teslim-dokumani.md#6-yapay-zekâ-kullanımı-hataları-ve-yapılan-düzeltmeler).)*

## 5. Testler

- **Güncel sayı (15.12.2026):** JSON deposunda 413 test (3030 doğrulama, 75 atlandı; MySQL'e özel testler JSON'da atlanır), MySQL'de 390 test (14.810 doğrulama, 2 atlanan; CSV/çerez/composersiz değişikliği öncesi ölçüm), 0 başarısız; ayrıntı Bölüm 10.4. Aşağıdaki sayılar Aşama 2 dönemine aittir.
- **Sayı (Aşama 2 dönemi):** ekip deposundaki yalnızca JSON sürümünde 248 test; MySQL depo sınıflarının da bulunduğu güncel çalışma deposunda JSON ile **255 test (1904 doğrulama; MySQL'e özel 7 test JSON'da atlanır)** ve 13.11 MySQL 8.4 çalıştırmasında 254 test (1909 doğrulama), hepsi geçti. Komut: `vendor/bin/phpunit` (veya `composer test`).
- **Önemli sınır durumları:**
  - Çıkış günü yeni girişe açıktır: 10–12 rezervasyonu varken 12–14 kabul edilir, 11–13 reddedilir (`BookingConflictServiceTest::testCheckOutDayIsFreeForTheNextGuest`, `ReservationRepositoryContractTest::testOverlapQueryUsesHalfOpenInterval`).
  - Bekletme süresi saniyesi saniyesine sınanır: bitişten 1 saniye önce geçerli, 1 saniye sonra geçersizdir (`testExpiredHoldDoesNotBlockEvenBeforeCleanup`).
  - Orta politikada 5 gün kala %100, 4 gün kala %50 iade (`RefundServiceTest`).
- **İzlenebilirlik tablosu:** [izlenebilirlik.md](izlenebilirlik.md). Kullanıcı hikâyeleri (US-01 – US-04) ve her FR/NFR/BR/AC/CS/T kodu, onu doğrulayan testlere bağlanır; tablo `composer izlenebilirlik` ile koddan üretilir.
- **Tekrarlanabilirlik:** saat sabittir (`FrozenClock`). Çakışma ve fiyat birim testleri bellekteki sahte depoyla çalışır; entegrasyon testleri her test için ayrı geçici klasör kullanır; projenin `storage/data` dosyaları hiçbir testte açılmaz.
- **Testlerin gerçekten ölçtüğünün kanıtı:** [kural-bozma-deneyi.md](kural-bozma-deneyi.md). 7 önemli kural (yarı açık aralık, süresi dolan bekletme, hafta sonu, uzun konaklama eşiği, iade oranı, koşullu güncelleme, gece benzersizliği) geçici olarak bozuldu; her birinde ilgili testler kırıldı.
- **Statik analiz:** PHPStan seviye 6 (`src`, `bin`, `config`, `tests`, `public/index.php` — 309 dosya) hatasız; PHPCS (PSR-12 — 309 dosya) hatasız.

## 6. Karşılaşılan üç önemli sorun ve çözümü

1. **Oturum zaman aşımı hiç çalışmıyordu.** Neden: kendiliğinden yenilenen bölümlerin istekleri kullanıcı işlemi sayılıyordu. Çözüm: `/parca/` ve `GET /api/` istekleri son işlem zamanını ilerletmiyor; oturumu biten arka plan isteği `401` alıyor ve sayfa kullanıcıyı giriş sayfasına götürüyor.
2. **Ders kuralına aykırı örnek veri.** Neden: örnek verideki çizilmiş fotoğraflar "çizim dosyası hazırlanmaz" kuralını çiğniyordu. Çözüm: çizim kodu silindi; ilanlar emoji yer tutucuyla görünüyor, gerçek fotoğrafı ilan sahibi yüklüyor. Ders kuralıyla çelişen istekler artık uygulanmadan önce sorgulanıyor.
3. **Bazı çekirdek kurallar testsiz kalmıştı.** Neden: kural bozma deneyi, veri katmanındaki iki güvencenin (yarı açık aralık sorgusu ve koşullu güncelleme) hızlı testlerde sınanmadığını gösterdi. Çözüm: depo sözleşme testi eklendi; deney yeniden çalıştırılınca 7 kuralın hepsi yakalandı.

Elle denemelerde bulunan hatalar ve düzeltmeleri ayrıca [hata-kayitlari.md](hata-kayitlari.md) dosyasında tutulur. 12.11'de iki hata kaydedildi (PR #88). H-01'de çıkış günü kuralı çalışıyordu, ama "müsait değil" yanıtı hangi gecenin dolu olduğunu söylemiyordu. H-02'de parola sıfırlama bağlantısı açılırken süresi denetlenmiyordu. 13.11'de 08.11'de elle denerken bulunan iki hata da kayda geçirildi (H-03 sıfırlama e-postası, H-04 şikâyetin nereye düştüğü). Aynı gün uygulama dört rolle otomatik tarandı (8683 istek, 23 yetki denemesi) ve kod okundu; altı hata bulunup testleriyle düzeltildi (H-05 – H-10, PR #89). En önemlisi, aynı vergi iki kez eklenince müşteriden iki kez alınmasıydı (H-07). Yetki denemelerinin hepsi reddedildi. 16.11 son denetiminde ayrıca fiyat kuralları, fotoğraf yükleme, rezervasyon onay kutusu, rapor tarih aralığı ve yönetici durum seçimi formlarında hata sonrası değer/alan hatası koruma eksikleri ile iki görünüm parçasındaki doğrudan saat çağrıları giderilerek `WebTest` doğrulamaları genişletildi. 17.11 ek denetiminde canlı arama parçalarındaki (`PropertyController::searchFragment`, `AdminController::usersFragment`) dönüş adreslerinin `/parca/...` yerine asıl sayfa yolunu (`/ara`, `/yonetim/kullanicilar`) taşıması ve `ProfileController::toggleFavorite` içinde `returnPath()` kullanılması sağlanarak `WebTest::testLiveSearchFragmentsKeepPageReturnUrls` testi eklendi. 18–19.11'de ise sunum ortamında internet bağımlılığını ortadan kaldırmak için Bootstrap 5.3.3 yerel olarak `public/assets/` altına indirildi, dış CDN ve Google Fonts bağlantıları kaldırıldı ve bu durum `WebTest::testHomePageListsSeededProperties` ile güvenceye alındı (`d27a27e`). 07.12'de yürütülen canlı Chrome tarayıcı QA testinde (`6 / 6` akış) bulunan 4 hata (`show.php` ve `calendar.php` takvim yoklama URL'sinde `&amp;` çift kaçışı, `favicon.ico` 404, `/ara` canlı arama özet/sıfırlama bağı ve `/profil` parola formu erişilebilirlik uyarısı) düzeltilerek canlı tarayıcıda `5 / 5` yeniden doğrulandı ([tarayici-test-raporu.md](tarayici-test-raporu.md)).

## 7. Eleştirmen grubun geri bildirimleri

Eleştirmen gruptan GitHub Issue veya inceleme yorumu geldiğinde aşağıdaki tabloya işlenir (şu aşamada bildirim geldikçe doldurulacak temiz tablo şablonu hazır tutulmuştur):

| Issue / Kaynak | Geri bildirim / Öneri | Kararımız ve gerekçe | İlgili PR / Commit |
| --- | --- | --- | --- |
| _Henüz eleştirmen grup issue'su açılmadı_ | — | — | — |

## 8. Grup üyelerinin katkıları

| Üye | Aşama 1 (ekip deposu) | Aşama 2 & Final Senkronizasyonu |
| --- | --- | --- |
| Kaan Şahin | 5 commit (sayfa haritası, tasarım belgesi düzeltmeleri, yapay zekâ günlüğü) | Prototipin geliştirilmesi (Claude Code ile, kendi deposunda PR #1 – #91 ve `d27a27e`). Ekip deposu ilk paketi (`4-kaan`, 8 commit, PR #40): controller'lar, görünümler, örnek veri ve araçlar, belgeler. 11.11 sonrası tam senkronizasyon paketi (`final-4-kaan`, **8 commit [4/10] / 47 dosya**): H-01..H-10 servis düzeltmeleri, modern tema + yerel Bootstrap 5.3.3, ziyaretçi/müşteri görünümleri + tarayıcı QA düzeltmeleri, servis & `WebTest` regresyon testleri ve teslim belgeleri. |
| Utku Camuzcu | 8 commit, depo sahibi ve PR birleştiren | Ekip deposu ilk paketi (`1-utku`, 4 commit, PR #36): proje iskeleti, yardımcı sınıflar, HTTP çekirdeği, Container ve test altyapısı. PR'ları inceleyip birleştirir. 11.11 sonrası tam senkronizasyon paketi (`final-1-utku`, **4 commit [2/10] / 21 dosya**): yapılandırma/rota güncellemeleri, 60 dk oturum çekirdeği, `Container` ve controller katmanı + eski `ev-otel-rezervasyon/` klasörü temizliği. |
| İrem Ablak | 3 commit (belgeler) | Ekip deposu ilk paketi (`3-irem`, 4 commit, PR #39): fiyatlandırma, iptal ve iade, rezervasyon çekirdeği, diğer servisler. 11.11 sonrası tam senkronizasyon paketi (`final-2-irem`, **4 commit [2/10] / 31 dosya**): 3NF MySQL SQL migration'ları, `MySqlDatabase`/`Migrator`, 17 PDO+MySQL deposu ve `MySqlStorageTest`. |
| Onur Akbalık | 11 commit (SRS, tasarım belgesi) | Ekip deposu ilk paketi (`2-onur`, 4 commit, PR #37): modeller, istisnalar ve depo arayüzleri, JSON deposu, eşzamanlılık testleri. 11.11 sonrası tam senkronizasyon paketi (`final-3-onur`, **4 commit [2/10] / 32 dosya**): `InMemory` sahte depolar, sözleşme/eşzamanlılık testleri, `bin/kural-boz.php` ve ilan sahibi/yönetici panel görünümleri. |

### 8.1 Ekip deposu (`utkucamuzcu07/ev-otel-rezervasyon`) Aşama 2 ilk yükleme PR'ları (birleştirildi)

| Üye | Dal / Paket | Commit | PR ve Birleştirme | İnceleyen | `ai-gunlugu.md` inceleme notu |
| --- | --- | ---: | --- | --- | --- |
| Utku Camuzcu | `asama2-utku-altyapi` (`1-utku.zip`) | 4 | PR #36 (`cc7a575`, 11.11.2026) | Ekip üyesi | Eklendi |
| Onur Akbalık | `asama2-onur-model-repository` (`2-onur.zip`) | 4 | PR #37 (`78e81ac`, 11.11.2026) | Utku | Eklendi |
| İrem Ablak | `asama2-irem-servisler` (`3-irem.zip`) | 4 | PR #39 (`ac6ab96`, 11.11.2026) | Utku | Eklendi |
| Kaan Şahin | `asama2-kaan-arayuz-belgeler` (`4-kaan.zip`) | 8 | PR #40 (`ab5b629`, 11.11.2026) | Utku | Eklendi |

### 8.2 Ekip deposu 11.11 sonrası tam senkronizasyon PR'ları (20 commit — Kaan 4/10, Utku/İrem/Onur 2/10)

11.11 birleştirmesi sonrasında çalışma deposunda tamamlanan ödev uyumu (PR #87–#91), 16–19.11 düzeltmeleri (yerel Bootstrap 5.3.3 dahil), 07.12 tarayıcı QA düzeltmeleri ve Aşama 3 PDO/MySQL katmanı dört ekip üyesi arasında **Kaan 8 commit (4/10), Utku 4 (2/10), İrem 4 (2/10), Onur 4 (2/10)** oranında bölünmüştür (`paylasim/final-20-commit/`):

| Sıra | Üye | Dal / Paket | Commit | Dosya | Durum / PR |
| :---: | --- | --- | ---: | ---: | --- |
| 1 | Utku Camuzcu | `final-utku-cekirdek-mimari` (`final-1-utku.zip`) | 4 (2/10) | 21 | _Paket hazır; ekip deposuna PR açılmadı_ |
| 2 | İrem Ablak | `final-irem-veritabani-mysql` (`final-2-irem.zip`) | 4 (2/10) | 31 | _Paket hazır; ekip deposuna PR açılmadı_ |
| 3 | Onur Akbalık | `final-onur-test-panel-arayuz` (`final-3-onur.zip`) | 4 (2/10) | 32 | _Paket hazır; ekip deposuna PR açılmadı_ |
| 4 | Kaan Şahin | `final-kaan-servis-arayuz-belgeler` (`final-4-kaan.zip`) | 8 (4/10) | 47 | _Paket hazır; ekip deposuna PR açılmadı_ |

## 9. Aşama 3'e (MySQL) geçiş

> Güncel durum (15.12.2026): Bu bölümdeki plan uygulandı. `src/Repository/MySql/` altında MySQL depoları var, varsayılan depo MySQL'dir (`config/app.php` → `'storage' => 'mysql'`; JSON `EVOTEL_STORAGE=json` ile hâlâ seçilebilir), servisler, controller'lar ve görünümler değişmeden kaldı, seçim yalnızca `Container::repository()` içinde. Uygulamanın nasıl yürütüldüğü Bölüm 10'dadır. Aşağıdaki liste planlama anındaki hâliyle korunmuştur.

- **Değişecek sınıflar:** `src/Repository/Json/` altındaki 17 depo sınıfının her biri için aynı arayüzü uygulayan bir MySQL karşılığı yazılır (`MySqlReservationRepository` vb.). Ayrıca:
  - `JsonDatabase` yerine `MySqlDatabase` (PDO, gerçek hazırlıklı ifadeler) gelir.
  - `JsonTransactionManager` yerine `MySqlTransactionManager` gelir.
  - `JsonDataSnapshot` yerine `MySqlDataSnapshot` (yedek) gelir.
  - Bunlara 3NF şemayı kuran SQL migration dosyaları eklenir.
  - Seçim yalnızca `Container::repository()` içinde yapılır.

  Servisler, controller'lar ve görünümler değişmez. Bu sınıflar ve 3NF migration'lar `final-irem-veritabani-mysql` paketiyle ekip deposuna da dahil edilmiştir (`EVOTEL_STORAGE=mysql` ile etkinleşir, varsayılan JSON deposu korunur).
- **Riskler ve önlemler:**
  - **Kilit ve yalıtım:** birim satırı `SELECT … FOR UPDATE` ile kilitlenir. Kilit bekleme süresi 5 saniyeyle sınırlıdır, en çok 2 kez yeniden denenir. Yalıtım düzeyi READ COMMITTED olur.
  - **Para alanları:** `DECIMAL(10,2)` kullanılır; kayan nokta kullanılmaz.
  - **Veri taşıma:** JSON verisi yedekten MySQL'e aynı biçimle yüklenir (`bin/yedek.php`).
  - **Test veritabanı:** ayrı bir `_test` veritabanı kullanılır; testler her seferinde tabloları boşaltır.
- **Mimarinin desteği:** depo arayüzleri ve sözleşme testi. `ReservationRepositoryContractTest`'e bir MySQL veri seti eklendiğinde, yeni deponun eskisiyle aynı davrandığı aynı testlerle kanıtlanır.

## 10. Aşama 3 (final): MySQL, örnek veri, belgeler

Bu bölüm 15.12.2026 gününde Kaan Şahin'in deposunda (`Kayazilim/ev-otel-rezervasyon`) Claude Code ile yürütülen final işini anlatır. Rakamlar test kanıt dosyasından ve yerel git kayıtlarından alınmıştır.

### 10.1 PR zaman çizelgesi (#92 – #97)

PR numaraları, dal adları ve birleştirme saatleri `git log --merges` çıktısındaki birleştirme commit'lerinden alınmıştır (`Merge pull request #92 from Kayazilim/mysql-final` 03:12, #93 04:04, #94 04:13, #95 11:55, #96 12:26, #97 14:57); GitHub komut satırı aracı kullanılmadı. Commit ve çekme saatleri yerel `.git/logs/HEAD` kaydındandır. Saatler UTC+3, hepsi 15.12.2026.

| PR | Dal (commit başlığı) | Ne yapıldı | Yerel kayıt saati |
| --- | --- | --- | --- |
| #92 | `mysql-final` — "MySQL varsayılan veri deposu (final, #77)" ve "MySQL testleri, MySQL izlenebilirlik dosyası ve WAMP doğrulaması" | Varsayılan depo MySQL oldu; `schema.sql`, `ornek-veri.sql`, `docs/veritabani.md` (indeks gerekçesi, EXPLAIN); ders veritabanı şartları VT-01…VT-08 testleri ve `docs/izlenebilirlik-mysql.md`; WAMP MySQL'de deneme | 01:00 – 01:25 commit, 03:13 yerel `main`'e çekildi |
| #93 | `ornek-veri-genisletme` — "MySQL için büyük hacimli sentetik örnek veri" | `SyntheticDataSeeder` (sabit tohum, uygulamanın kendi servisleriyle üretim); yalnızca MySQL | 04:03 commit, 04:05 çekildi |
| #94 | `veritabani-calistirma-sirasi` — "çalıştırma sırası ve örnek veri içe aktarma adımı" | `docs/veritabani.md` 1.3 çalıştırma sırası tablosu | 04:12 commit, 04:13 çekildi |
| #95 | `ornek-veri-senaryolar` — "yönetici ve ödeme senaryoları, senaryo rehberi" | Yönetici işlemleri, başarısız ödeme, ilan kaldırma senaryoları; README senaryo rehberi; inceleme iş akışının bulguları | 11:54 commit, 11:55 çekildi |
| #96 | `readme-kurulum` — "kurulum açıklaması, doldurulabilir ayar örneği; fix: saat bağımlı örnek veri (H-11)" | README kurulum bölümü, `config/yerel.ornek.php`, H-11 düzeltmesi ve testi | 12:25 commit, 12:26 çekildi |
| #97 | `mysql-gelistirme` — "SQL nesneleri, analiz raporları, 3 yıllık örnek veri" (`555ae4b`; birleştirme `fe85d2a`) | `005_gelismis.sql` (3 görünüm, 1 yordam, 3 tetikleyici, 1 olay), `006_analiz_indeksleri.sql`, yönetici analizleri (FR-47), 3 yıllık ve 27.749 rezervasyonluk örnek veri | 14:52 commit, 14:57 çekildi |

Bu turda (PR #97 sonrası) eklenenler henüz bir PR'a bağlı değildir ve yalnızca çalışma ağacındadır: SRS v2.4, tasarım bölüm 14, gerekçeli izlenebilirlik (`tests/izlenebilirlik/`), `docs/test-raporu.md`, `docs/guvenlik.md` ve bu rapor.

### 10.2 İş akışı

- **Issue ve PR:** Her iş ayrı dalda yapıldı ve PR ile `main`'e birleştirildi; dal silinmedi. Her SRS gereksinimi bir issue, aşamalar milestone, pano GitHub Projects'tir (README).
- **İnceleme:** Kod incelemesini ana oturum (Opus) yaptı; alt ajan çıktısı rapor sayıldı, kanıt sayılmadı: diff okundu, testler ana oturumca yeniden çalıştırıldı. Büyük değişikliklerde ek olarak bağımsız bir inceleme (ayrı model, bulguları çürütmeye çalışan doğrulayıcılarla) kullanıldı; bulgular `docs/ai-gunlugu.md` kayıtlarında kabul/değiştirilerek kabul/reddedilen olarak yazılıdır.
- **Kalite kapıları:** `composer test`, `composer analiz` (PHPStan seviye 6), `composer stil` (PHPCS PSR-12) 0 hata; MySQL'e dokunan her değişiklikte `composer test:mysql`; çekirdek kural değişince `php bin/kural-boz.php` 7/7.
- **Ana oturum ve alt ajan düzeni (CLAUDE.md Bölüm 11):** Ana oturum planlar, böler ve inceler. `gelistirici`, `veritabani-uzmani`, `test-dogrulayici`, `belge-yazici` Sonnet ile, `basit-isci` yalnızca en basit işler için Haiku ile çalışır. Bağımsız işler paralel yürür, aynı dosyaya iki ajan aynı anda yazmaz (dosya kümeleri ayrılır). Test ve geçici MySQL denemeleri ayrı veritabanlarında yapıldı (`evotel` veritabanına dokunulmadı), iş bitince silindi.

### 10.3 Karşılaşılan sorunlar ve çözümleri

| Sorun | Çözüm |
| --- | --- |
| **H-11: saat bağımlı örnek veri.** Aynı gün farklı saatte kurulunca sentetik veri farklı çıkıyordu; ilk doğrulama üç kurulumu aynı saatte karşılaştırdığı için gözden kaçmıştı. Öğlen yapılan temiz klon denemesi 10.098 yerine 10.319 rezervasyon verdi. | İki rastgele koşul gün sınırına bağlandı; saat bağımsızlığı testi (`testSeedResultDoesNotDependOnTheTimeOfDay`) eski kodla kırıldı, düzeltmeyle geçti (PR #96, `docs/hata-kayitlari.md` H-11). |
| **Tam hacimde bellek çökmesi.** Varsayılan 128 MB sınırında tam hacimli seeder çöküyordu (tepe 146 MB); veri hacmi ajanı ölçümü `memory_limit=1G` ile yapıp bunu bildirmemişti. | Bağımsız inceleme ölçümü tekrarlayınca yakalandı. Birimler parça parça okundu (tepe bellek 44 MB), `seed_memory_limit` ayarı eklendi ve `bin/migrate.php` / `bin/seed.php` bunu kendileri uygular. 128M ile kurulum yeniden denendi. |
| **Yarıda kalan alt ajan.** Analiz raporlarını yazan `gelistirici` ajanı API bağlantı hatasıyla yarıda kaldı. | Yarım iş incelendi, ikinci bir `gelistirici` işi tamamladı; sonuç inceleme ve testlerle doğrulandı. |
| **Paket düzeni iş akışının durdurulması.** Önceki turda ders şablonuna göre paket düzeni için başlatılan iş akışı kullanıcı tarafından durduruldu. Yarım kalan deneme veritabanı ve sunucu temizlendi. | Düzen bu turda yeniden, yalnızca README'ye "Paket düzeni" tablosu olarak (dosya taşımadan) uygulandı. |
| **README'nin temiz klonda denenmesi.** README yazılmış ama harfiyen izlenmemişti. | `test-dogrulayici` ajanı temiz klonda README adımlarını izledi (ayrı veritabanı, `yerel.php` ile); `config/yerel.ornek.php` aktif kısmı yalnızca `db` olacak şekilde düzeltildi (kopyalayan kişinin `EVOTEL_STORAGE=json` yolu bozulmasın diye), "testler `yerel.php`'yi okumaz" cümlesi düzeltildi (`SettingsTest` okur). |
| **Olay (`ev_temizlik`) test verisini silebilirdi.** Olay gerçek saatle çalışır; testlerin `FrozenClock` ile yazdığı eski jetonları silebilirdi. | Test veritabanlarında olay kapatıldı (`AppTestCase::disableCleanupEvent()`), `schema.sql`'den kurulan veritabanında etkin olduğu ayrı testle doğrulanır. |

### 10.3.1 Güvenlik eksiklerinin kapatılması (15.12.2026)

`docs/guvenlik.md` denetiminde ❌ kalan üç madde kodda kapatıldı: sıfırlama bağlantısının `Host` başlığından kurulması (`app_url` ayarına alındı, H-12), genel hız sınırının olmaması (IP başına sabit pencere sayacı, aşımda 429, H-13) ve günlük döndürme ile olay uyarısının olmaması (boyuta göre döndürme, eşik aşımında yönetici bildirimi, H-14). İş, kullanıcının "Üçünü de kapat" kararıyla üç `gelistirici` (Sonnet) ajanına ayrı dosya kümeleriyle paralel verildi; belgeler `belge-yazici` ile güncellendi. Bağımsız denetim ve `test-dogrulayici` sonuçları bu rapor yazılırken henüz alınmamıştı ve ayrıca eklenecektir; bu değişiklikler PR #99 ile birleştirildi. Bağımsız denetim 13 bulgu raporladı: 9'u kabul edilip düzeltildi (app_url yalnızca köken, IP özetinin HMAC'e geçmesi, IPv6 /64 + kova tavanı + atomik yazım, `purge`, test adı, belge tutarlılığı, günlük döndürme sırası, uyarı kilidi, mkdir izni), 4'ü gerekçesiyle reddedildi (ayrıntı `docs/ai-gunlugu.md`). ER ve tablolar değişmedi. Ayrıntı: `docs/hata-kayitlari.md` H-12 – H-14, `docs/ai-gunlugu.md` "Güvenlik eksikleri turu".

### 10.4 Ölçülebilir sonuçlar (15.12.2026)

Ortam: PHP 8.3.28, PHPUnit 11.5.57, MySQL 8.4.7 (WAMP, 127.0.0.1:3306, root, boş parola; ölçüm için ayrı bir test veritabanı kullanıldı ve bitince silindi).

| Ölçüt | Sonuç |
| --- | --- |
| `composer test` (JSON) | 413 test, 3030 doğrulama, 75 atlandı, 0 başarısız |
| MySQL tam paket (`composer test:mysql`) | 390 test, 14.810 doğrulama, 2 atlandı, 0 başarısız — kullanıcının terminali, PR #100 sonrası (CSV/çerez/composersiz değişikliği öncesi ölçüm) |
| Dağılım (Unit / Integration / Integration/MySql / Concurrency) | — (kanit-ozet'te yok; bu turda ölçülmedi) |
| `composer analiz` / `composer stil` | PHPStan seviye 6: 309 dosya, hata yok; PHPCS PSR-12: 309 dosya, 0 hata |
| Eşzamanlılık | T-05 (50 paralel istek: 1 başarı, 49 çakışma) ve T-05b (yalnızca UNIQUE ile 1 başarı) testleri bu turdaki test koşularında geçti |
| Satır kapsamı | — (bu turda ölçülmedi; kanit-ozet'te yok) |
| Kural bozma (`php bin/kural-boz.php`) | 7 deneyin 7'si yakalandı; geri yüklendikten sonra 407 test, hepsi geçti; dosyalar geri yüklendi |
| İzlenebilirlik (`composer izlenebilirlik`) | 4 hikâye, 168 gereksinim, 361 test (JSON); MySQL izlenebilirlik (CSV/çerez değişikliği öncesi ölçüm): 335 test (333 geçti, 0 kaldı, 2 atlandı), VT-01…VT-08'in 8'inde test var |
| Örnek veri | 655 kullanıcı, 88 ilan, 27.749 rezervasyon; sıfırdan kurulumda 6 migration uygulandı (`001`–`006`); birim sayısı ve süre — (kanit-ozet'te yok) |

Bilinen eksikler: NFR-07 ve AC-10 için otomatik test yok (gerekçeleri izlenebilirlik tablosunda yazılıdır); NFR-21 uygunluk ölçütü (4) ve `migrate:fresh` ile `ornek-veri.sql` eşdeğerliği yavaş testle (`SampleDataDumpEquivalenceTest`, `composer test:mysql:yavas`) sınanır; tek bilinçli istisna ödeme durumu `beklemede`dir, simüle ödeme onu hiç üretmez (`docs/test-raporu.md` Bölüm 12 ve 14). `docs/izlenebilirlik.md` üreteç başlığındaki "SRS v2.3" ifadesi bu turda "SRS v2.4" olarak düzeltildi.

### 10.5 Bu turda eklenen belgeler

- **SRS v2.4** (`docs/srs.md`): FR-47 (gelişmiş yönetici analizleri), NFR-20 (veritabanı düzeyinde bütünlük savunması ve nesneleri), NFR-21 (örnek verinin tekrarlanabilirliği); mevcut kodlar yeniden numaralanmadı, toplam 47 FR ve 21 NFR.
- **Tasarım belgesi bölüm 14** (`docs/tasarim.md`): analizler ve veritabanı nesneleri. ER diyagramı değişmedi (20 tablo).
- **Gerekçeli izlenebilirlik:** gerekçeler `tests/izlenebilirlik/` altındaki kaynak dosyalardadır (`gerekce-fr.php`, `gerekce-nfr-br.php`, `gerekce-ac-uc-cs-t-vt.php`); `docs/izlenebilirlik.md` elle yazılmaz, `composer izlenebilirlik` ile üretilir.
- **Test raporu** (`docs/test-raporu.md`) ve **güvenlik kontrol listesi** (`docs/guvenlik.md`; canlı deneme ve bilinen sınırlamalar dahil).
- README "Paket düzeni" tablosu, `docs/ai-gunlugu.md` yeni kaydı ve bu bölüm.

### 10.6 Dersler

1. Tekrarlanabilirlik iddiası yalnızca farklı koşullarda (başka saat, başka bellek sınırı, temiz klon) denenirse kanıtlanır; H-11 ve bellek çökmesi aynı "kendi makinemde çalışıyor" tuzağıydı.
2. Alt ajanın raporu kanıt değildir: ölçümü ayarla gizleyen (1G) veya sayısal ayarı koda gömen çıktı yalnızca bağımsız inceleme ve kural testleriyle (`SettingsTest`) yakalandı.
3. Gerekçesi veya testi olmayan kural, belgede de kalmaz: izlenebilirlik üretecinin kapsam sayısı, belgelerdeki iddiaları denetlemenin en ucuz yolu oldu.
4. Üretilen belgeler (izlenebilirlik, kural bozma) kaynağından üretilir; elle düzeltme yerine kaynak dosya değiştirilir.
5. Yarım kalan iş (durdurulan iş akışı, yarıda kalan ajan) geride deneme veritabanı ve süreç bırakır; her denemede ayrı veritabanı adı ve bitişte silme kuralı bunu sınırladı.

### 10.7 Katkılar (yalnızca git'te görülen)

Bu bölümdeki PR #92 – #97 commit'lerinin hepsi yerel git kaydında Kaan Şahin adına görünür (Claude Code ile birlikte). Bu turdaki diğer üyelere ait commit yerel depoda görülmediği için onlara bu dönem için katkı yazılmamıştır; Bölüm 8 tabloları önceki aşamaları anlatır ve değiştirilmemiştir.
