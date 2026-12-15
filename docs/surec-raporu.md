# Süreç Raporu · Aşama 2 (Veritabanısız Çalışan Prototip)

Proje 12 · EvOtel · Otel / Kiralık Ev Rezervasyon Sistemi · Gümüşhane Üniversitesi, PHP Programlama
Ekip: Kaan Şahin (proje yöneticisi), Utku Camuzcu (mimar), İrem Ablak (veritabanı ve test), Onur Akbalık (arayüz ve dokümantasyon)
Rapor tarihi: 11.12.2026
Tamamlayıcı teknik teslim belgesi: [asama2-teslim-dokumani.md](asama2-teslim-dokumani.md) (plan–dosya/fonksiyon eşlemesi, use case haritası, arayüzler, 10 analiz sonucu, 29 test dosyası haritası ve yapay zekâ düzeltmeleri) · Tarayıcı QA raporu: [tarayici-test-raporu.md](tarayici-test-raporu.md)

> Not: Aşama 2'nin ilk 20 commit'lik katmanlı aktarımı 11.11.2026 tarihinde ekip deposuna (`utkucamuzcu07/ev-otel-rezervasyon`) PR #36, #37, #39 ve #40 ile birleştirilmiştir. 11.11 sonrası yapılan Aşama 2 güncelleme/hata düzeltmeleri ile Aşama 3 PDO + MySQL katmanını içeren 20 commit'lik tam senkronizasyon paketleri ve eleştirmen grubun GitHub Issue numaraları tamamlandıkça Bölüm 7 ve Bölüm 8'deki tablolara işlenir.

## 1. Proje ne yapıyor, çekirdek problem ne?

EvOtel, otel odası ve kiralık ev rezervasyonu için bir web uygulamasıdır. İlan sahibi ilan ve oda (birim) açar, fiyat kurallarını ve takvimi yönetir; misafir tarih aralığına göre müsait yerleri arar, gecelik fiyat dökümünü görüp rezervasyon yapar ve iptal eder; yönetici kullanıcıları, ilanları ve şikâyetleri yönetir, doluluk ve gelir raporunu görür. Aşama 2'de veriler `storage/data` altındaki JSON dosyalarındadır; veritabanı yoktur.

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

*(Tüm 15 vaka ve reddedilen yapay zekâ önerileri için: [ai-gunlugu.md](ai-gunlugu.md) ve [asama2-teslim-dokumani.md Bölüm 6](asama2-teslim-dokumani.md#6-yapay-zekâ-kullanımı-hataları-ve-yapılan-düzeltmeler).)*

## 5. Testler

- **Sayı:** ekip deposundaki yalnızca JSON sürümünde 248 test; MySQL depo sınıflarının da bulunduğu güncel çalışma deposunda JSON ile **255 test (1904 doğrulama; MySQL'e özel 7 test JSON'da atlanır)** ve 13.11 MySQL 8.4 çalıştırmasında 254 test (1909 doğrulama), hepsi geçti. Komut: `vendor/bin/phpunit` (veya `composer test`).
- **Önemli sınır durumları:**
  - Çıkış günü yeni girişe açıktır: 10–12 rezervasyonu varken 12–14 kabul edilir, 11–13 reddedilir (`BookingConflictServiceTest::testCheckOutDayIsFreeForTheNextGuest`, `ReservationRepositoryContractTest::testOverlapQueryUsesHalfOpenInterval`).
  - Bekletme süresi saniyesi saniyesine sınanır: bitişten 1 saniye önce geçerli, 1 saniye sonra geçersizdir (`testExpiredHoldDoesNotBlockEvenBeforeCleanup`).
  - Orta politikada 5 gün kala %100, 4 gün kala %50 iade (`RefundServiceTest`).
- **İzlenebilirlik tablosu:** [izlenebilirlik.md](izlenebilirlik.md). Kullanıcı hikâyeleri (US-01 – US-04) ve her FR/NFR/BR/AC/CS/T kodu, onu doğrulayan testlere bağlanır; tablo `composer izlenebilirlik` ile koddan üretilir.
- **Tekrarlanabilirlik:** saat sabittir (`FrozenClock`). Çakışma ve fiyat birim testleri bellekteki sahte depoyla çalışır; entegrasyon testleri her test için ayrı geçici klasör kullanır; projenin `storage/data` dosyaları hiçbir testte açılmaz.
- **Testlerin gerçekten ölçtüğünün kanıtı:** [kural-bozma-deneyi.md](kural-bozma-deneyi.md). 7 önemli kural (yarı açık aralık, süresi dolan bekletme, hafta sonu, uzun konaklama eşiği, iade oranı, koşullu güncelleme, gece benzersizliği) geçici olarak bozuldu; her birinde ilgili testler kırıldı.
- **Statik analiz:** PHPStan seviye 6 (`src`, `bin`, `config`, `tests`, `public/index.php` — 261 dosya) hatasız; PHPCS (PSR-12 — 261 dosya) hatasız.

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
| 1 | Utku Camuzcu | `final-utku-cekirdek-mimari` (`final-1-utku.zip`) | 4 (2/10) | 21 | _Paket hazır, PR açılacak_ |
| 2 | İrem Ablak | `final-irem-veritabani-mysql` (`final-2-irem.zip`) | 4 (2/10) | 31 | _Paket hazır, PR açılacak_ |
| 3 | Onur Akbalık | `final-onur-test-panel-arayuz` (`final-3-onur.zip`) | 4 (2/10) | 32 | _Paket hazır, PR açılacak_ |
| 4 | Kaan Şahin | `final-kaan-servis-arayuz-belgeler` (`final-4-kaan.zip`) | 8 (4/10) | 47 | _Paket hazır, PR açılacak_ |

## 9. Aşama 3'e (MySQL) geçiş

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
