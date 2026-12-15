# Yapay Zekâ Kullanım Günlüğü

Ders kuralı: kodlamada yapay zekâ kullanılabilir, ancak grubun her üyesi projenin her bölümünü açıklayabilmelidir. Bu dosyada her yapay zekâ kullanımı; kimin, ne zaman, hangi araçla, ne amaçla kullandığı ve çıktının nasıl doğrulandığıyla birlikte kayıt altına alınır. Her üye kendi kullanımını yeni bir satır/başlık olarak ekler.

## Kayıt biçimi

| Alan | Açıklama |
| --- | --- |
| Tarih | Kullanım tarihi |
| Üye | Aracı kullanan grup üyesi |
| Araç / model | Örn. Claude Code (Claude Opus 5.5), ChatGPT, Copilot |
| Amaç | Ne için kullanıldı |
| İstem özeti | Yapay zekâya ne verildi (bağlam: SRS, tasarım, ders kuralları) |
| Çıktı | Ne üretildi (dosyalar) |
| Doğrulama | Üyenin nasıl kontrol ettiği, neyi değiştirdiği veya reddettiği |

## Yapay zekânın yanıldığı, eksik kaldığı veya önerisinin reddedildiği durumlar

Aşağıdaki örnekler kayıtlardan derlendi. Her birinde yapay zekânın önerisi veya ürettiği kod sorunluydu ya da kurala aykırıydı; sorun test, ölçüm veya kod incelemesiyle fark edildi ve düzeltildi.

| Tarih | Yapay zekânın önerisi / ürettiği | Sorun | Nasıl fark edildi | Ne yapıldı |
| --- | --- | --- | --- | --- |
| 15.12 | Hız sınırı deposunda "ham IP yazılmaz" gerekçesiyle tuzsuz SHA-256, IPv6 için ayrım yok, `ftruncate`+`fwrite` ile yazma | Tuzsuz özet IPv4'te geri çözülür (takma adlandırma, anonimleştirme değil); IPv6 /64 içinde adres döndürerek sınır atlatılır; yarım yazım sayaçları sıfırlar; `app_url` yoluyla WAMP bağlantısı bozulur; test adı iddiayla uyuşmuyordu | Bağımsız kod denetimi (`git diff` okuması) | HMAC + tuz, /64, kova tavanı, `.tmp`+`rename`, yalnızca köken `app_url`, test yeniden adlandırıldı |
| 08.11 | "İlanların resimleri olsun" isteği üzerine örnek veriye PHP GD ile çizilmiş 36 ilan fotoğrafı | Ders kuralına aykırıydı: "Resim, ikon veya çizim dosyası hazırlanmaz." Yapay zekâ isteği uygularken kuralla çeliştiğini söylemedi. | 09.11 kural denetiminde ders belgesi madde madde yeniden okunurken | Önce kapatıldı (PR #84), 10.11'de çizim kodu depodan silindi (PR #86). Kural dışı istekler artık uygulanmadan önce sorgulanıyor. |
| 08.11 | Parola sıfırlama e-postasını yalnızca `storage/mail` klasörüne yazan ilk sürüm | Kullanıcı sıfırlama bağlantısını hiçbir yerde göremiyordu (yetersiz çözüm). | Uygulamayı deneyen grup üyesi bildirdi | Geliştirme posta kutusu (`/posta-kutusu`) ve isteğe bağlı gerçek SMTP eklendi (PR #81). "Kayıtlı olmayan adrese de aynı mesaj" davranışı bilinçli olduğu (hesap varlığı sızdırılmaz) için korundu ve açıklandı. |
| 10.11 | 5 saniyede bir yenilenen sayfa bölümleri | Her yenileme isteği oturumun son işlem zamanını ilerletiyordu; 30 dakikalık oturum zaman aşımı hiç çalışmıyordu. | Kod incelemesi; ardından zaman aşımı geçici sunucuda 1 dakikaya indirilerek tarayıcıda denendi | Kendiliğinden yenilenen istekler işlem sayılmadı, oturumsuz istekler 401 alıyor; testleri eklendi (PR #86). |
| 10.11 | Arayüz renk paleti | İkincil gri metin kırık beyaz zeminde 4,47:1 kontrastla WCAG 2.1 AA (4,5:1) altında kaldı (SRS NFR-12). | 26 sayfada tarayıcıda otomatik kontrast ölçümü | Renk `#5f6672` yapıldı; klavye odağı ve seçim listeleri de düzeltildi (PR #86). |
| 12.11 | Rezervasyon durumunu JSON ile yenileyen yeni uç (`/api/...`) | 10.11'de düzeltilen hata yeni uçta tekrarlanıyordu: JSON yenileme istekleri oturumu yine uzatıyordu. | Değişiklik gözden geçirilirken | Arka plandaki `GET /api/` istekleri de işlem sayılmadı; test eklendi. |
| 12.11 | Çekirdek birim testlerinin bellekteki sahte depoya taşınması | Taşıma sonrasında JSON deposunun yarı açık aralık sorgusu ve koşullu güncellemesi hızlı test grubunda hiçbir testle sınanmıyordu (kural bozulunca 0 test kırıldı). | `bin/kural-boz.php` kural bozma deneyi | Aynı testleri hem JSON deposunda hem sahte depoda çalıştıran `ReservationRepositoryContractTest` eklendi; deney yeniden çalıştırıldı. |
| 10.11 | Parola sıfırlama sayfasının bağlantıyı denetlemediği, denetimde fark edildi ama "yalnızca raporlanacak" diye bırakıldı | Bağlantı 60 dakikadan sonra da açılıyor ve formu gösteriyordu; kullanıcı bağlantıyı "hep geçerli" sandı. | 12.11'de grup üyesi uygulamayı elle denerken | Sayfa açılırken de aynı denetim yapılıyor, geçersizse form gösterilmiyor (hata kaydı H-02). |
| 08.11 | Yapay zekânın yazdığı "müsait değil" yanıtı | Hangi gecenin dolu olduğunu söylemiyordu; doğru çalışan çıkış günü kuralı bozukmuş gibi göründü. | 12.11'de grup üyesi uygulamayı elle denerken | Dolu geceler listeleniyor (hata kaydı H-01). |
| 08–12.11 | Yapay zekânın yazdığı ilan sahibi formları, fiyat kuralı servisi, parola değiştirme ve şikâyet servisi | Altı hata testlerden kaçmıştı: adresteki dizi değeri sayfaya dosya yoluyla PHP uyarısı basıyordu, takvimde geçersiz ay 500 veriyordu, aynı vergi iki kez eklenip iki kez alınıyordu, geçersiz seçim değeri sessizce varsayılana dönüyordu, parola değişince eski sıfırlama bağlantısı açık kalıyordu, şikâyette ilan ile rezervasyon uyuşmasa da kayıt açılıyordu. | 13.11'de dört rolle her sayfa ve form tuhaf girdilerle otomatik tarandı (8683 istek), kod okundu | Hepsi düzeltildi ve testi yazıldı (hata kayıtları H-05 – H-10). |
| 14.11 | Lovable'dan istenen Airbnb/Booking tarzı yeniden tasarım (11 ekran) | Lovable işin yarısında durdu. Belirteçleri ve ilk üç sayfayı yazdı; ana sayfa, arama ve üst menü dosyalarında derleme hatası bıraktı, diğer ekranları hiç yapmadı. Yanıtının sonunda "kısmi kaldı" dedi. | Lovable'ın yanıtı ve değişiklik listesi okunurken | Hata düzeltmesi için ek kredi harcanmadı. Yalnızca tasarım belirteçleri alındı; bütün ekranlar PHP görünümlerinde ve Bootstrap ile elle uygulandı. |
| 10.11 | Ekip deposu paketlerinde, ekip deposundaki eski `src/Model/Property.php` dosyasını silme adımı | O dosyanın yerine bizim sürümümüz yazılıyordu; silme adımı yeni dosyayı da silecekti. | Paket betiği çalıştırılmadan önce gözden geçirilirken | Adım kaldırıldı; paketler ekip deposunun kopyasına sırayla uygulanarak denendi. |
| 16.11 | Form değerlerinin korunması (12.11 PR #87) ve test saat bağımlılığı | PR #87 sonrası yapılan denetimde `views/host/pricing.php` içinde `$old` dizisinin tanımlanıp hiç kullanılmadığı, `photos.php` oda seçimi ile `preview.php` onay kutusunun sıfırlandığı, `report.php` hatalı tarihte girdilerin ezildiği, yönetim satır içi formlarında `durum` alan hatasının basılmadığı ve `_calendar.php` / `_reservations_table.php` parçalarının `FrozenClock` yerine sistem saatini (`date()`, `new DateTimeImmutable('today')`) çağırdığı görüldü. | Aşama 2 ödev maddeleri (Bölüm 1–8) kod tabanında görünüm görünüm taranırken | Tüm eksik formlarda değer/alan hatası korundu; `Kernel` üzerinden `clockNow` paylaşılarak görünümler `ClockInterface`'e bağlandı ve `WebTest` doğrulamaları eklendi. |
| 15.12 | Sentetik örnek verinin JSON deposunda da (1/6 hacimle) üretilmesi ve bunun için `JsonDatabase` benzersizlik denetimine dizin eklenmesi | Tam hacimde JSON yüklemesi 160 sn sürüp 128 MB bellek sınırını aştı; küçültmek için ek ayar (`demo_ek_json_bolen`) ve JSON çekirdek koduna değişiklik gerekti. Kullanıcı JSON deposunun olduğu gibi kalmasını istedi. | Ölçüm (süre/bellek) ve kullanıcının değerlendirmesi | `JsonDatabase` değişikliği geri alındı, bölen ayarı kaldırıldı; sentetik veri yalnızca MySQL'de üretiliyor, JSON'da 0 olduğu testle doğrulanıyor. |
| 15.12 | Örnek veride yönetici kısıtlamasının tarihini "hesap açılışı + 30 gün" yapan ilk sürüm | Kısıtlı hesaplar kısıtlamadan aylar sonra rezervasyon, yorum ve şikâyet yapıyor görünüyordu; uygulamada kısıtlı hesap giriş yapamaz. | Bağımsız inceleme iş akışı (doğrulayıcı ajan da gerçek dedi) | Kısıtlama son müşteri işleminden sonraya alındı; teste sıra denetimi eklendi (eski kodla kırıldığı denendi). |
| 15.12 | Seeder'a yeni metodu metin eşleşmesiyle yerleştiren düzenleme | Eşleşme yanlış yere denk geldi, dosyanın büyük bir bölümü silindi. | `php -l` geçtiği hâlde metot listesi ve diff boyutu kontrol edilirken | Dosya `git checkout` ile geri alındı; değişiklik "tam olarak bir eşleşme" denetimli betikle yeniden uygulandı. |
| 15.12 | Önceki oturumda "üç kurulum birebir aynı" doğrulaması | Doğrulama aynı saat diliminde, aynı saatlerde yapılmıştı; örnek verinin kurulum saatine bağlı olduğu gözden kaçtı. | Temiz klon denemesi öğlen yapılınca rezervasyon sayısı 10.098 yerine 10.319 çıktı | Rastgele sayı çeken iki koşul gün sınırına bağlandı, saat bağımsızlığı testi eklendi (hata kaydı H-11). |
| 15.12 | İlk README düzenlemesindeki "Testler `config/yerel.php`'yi okumaz" cümlesi | `SettingsTest` yerel dosyayı okuyor; `yerel.php`'de ayar adı değiştiren herkeste `composer test` kırılıyordu. | Bağımsız denetçi kodu okuyunca | Metin düzeltildi; `SettingsTest` yerel dosyayı hesaba katacak şekilde güncellendi. |
| 15.12 | Veri hacmi ajanı (C): tam hacim ölçümünü `php -d memory_limit=1G` ile yapıp raporladı | Varsayılan 128M sınırında seeder çöküyordu (önce tepe 146 MB); ajan bunu bildirmedi, kurulum komutu başka makinede çökecekti. | Bağımsız inceleme (opus) ölçümü kendisi tekrarlayınca | Birimler parça parça okunur hâle getirildi (tepe 44 MB), `seed_memory_limit` ayarı eklendi, `migrate.php` ve `seed.php` bunu uygular; 128M ile kurulum denendi. |
| 15.12 | Analiz ajanı (B): en az rezervasyon, ilk N ve trend ay sayısı eşiklerini koda gömdü | CLAUDE.md Bölüm 4'e aykırı: sayısal ayarlar yalnızca `config/app.php`'de olmalı. | Bağımsız inceleme ve `SettingsTest` kuralı | `analiz_min_rezervasyon`, `analiz_ilk_n`, `analiz_trend_ay` anahtarlarına taşındı. |
| 15.12 | SQL nesneleri ajanı (A): `ev_temizlik` olayını test veritabanında da açık bıraktı | Olay gerçek `NOW()` ile çalışır; testlerin `FrozenClock` ile yazdığı eski jeton ve kilit satırlarını silebilirdi. Ajan bu riski düşünmedi. | Bağımsız inceleme | Test veritabanlarında olay `DISABLE` edilir (`AppTestCase::disableCleanupEvent()`); `schema.sql`'den kurulan taze veritabanında etkin olduğu ayrı testle doğrulanır. |
| 15.12 | CLAUDE.md Bölüm 8'deki hata numarası: "sonraki H-16" yazıldı (Ajan6 H-15–H-18 kullandığı için yanlıştı) | Numara çakışacaktı; sıradaki numara H-19'dur | `docs/hata-kayitlari.md` son numarası kontrol edildi | Ayrı Haiku ajanıyla H-19 olarak düzeltildi. |
| 15.12 | Tutarlılık denetimi düzeltmesi: `ArchitectureTest`'e yeni kural testleri düzeltmeden sonra yazıldı | CLAUDE.md Bölüm 7 sırasına (önce hatayı yakalayan test, sonra düzeltme) aykırı; testin eski kodla kırıldığı doğrudan gösterilmedi. | Ana oturum diff'i okurken | Eski kodun desenleri diff'ten teyit edildi (eski `Container`'da `'SELECT id FROM users'`, eski `BackupService`'te `file_get_contents`); testlerin bunları yakaladığı bu kanıtla gerekçelendirildi. |
| 15.12 | Kapı ajanı (`test-dogrulayici`): yeni dosyalarda CRLF satır sonu bildirdi | Yanlış pozitifti: Git Bash'te `grep -c $'\r'` yanlış sayı verdi; dosyalar LF idi. | Ana oturum baytları PHP `substr_count` ile saydı | CR sayısı 0 çıktı, dosyalara dokunulmadı. Satır sonu denetimi PHP ile yapılıyor. |

Reddedilen veya değiştirilen öneriler:

- Lovable'ın ürettiği React arayüz kodu kullanılmadı (ders kuralı: framework yasak); yalnızca renk, yazı ve boşluk değerleri alındı, arayüz PHP görünümleri ve Bootstrap ile yazıldı.
- Varsayılan veri deposunu MySQL'e çevirmek Aşama 2'de reddedildi (Aşama 2 kuralı: veriler JSON dosyalarında); MySQL varsayılanı final aşamasına bırakıldı (GitHub #77).
- Bildirim sayacının 15 saniye olan yenileme aralığı, ders kalıbındaki "birkaç saniyede bir" ifadesine göre 5 saniyeye indirildi (PR #85).

## Kayıtlar

### 15.12.2026 · Kaan Şahin · Claude Code (Opus 5.5 + Sonnet/Haiku alt ajanlar) · Oturum çerezi, Composer'sız çalışma, örnek veri parçalama, CSV takvim içe aktarma

| Alan | İçerik |
| --- | --- |
| Amaç | Oturum çerezinin var olup olmadığını denetlemek; takvim için CSV ile toplu veri almak; phpMyAdmin yükleme sınırına takılmamak; uygulamanın `vendor/` (Composer) olmadan açılmasını sağlamak. Kullanıcı yalnızca kontrol istedi. |
| İstem özeti | `gelistirici` (Sonnet) ×2: çerez + Composer'sız yükleyici; CSV içe aktarma. `veritabani-uzmani` (Sonnet): `ornek-veri.sql`'i 18 parçaya bölen betik. `test-dogrulayici` (Sonnet): tam doğrulama. `belge-yazici` (Sonnet): bu belge güncellemesi. Ana oturum (Opus) yalnızca denetçi: diff'i okudu, kapıları çalıştırdı. |
| Çıktı | `src/Core/Session.php` (`cookieParams()`, `headers_sent()` koruması, SameSite ayardan), `session_samesite`; `src/autoload.php` + `src/bootstrap.php`; `bin/ornek-veri-bol.php` + `database/ornek-veri-parcalar/` (18 parça, en büyüğü 1.894.481 bayt); `src/Service/CalendarImportService.php`, `POST /panel/takvim/csv`, `GET /panel/takvim/csv-ornek`; 5 yeni test dosyası; README, SRS FR-22/NFR-15, `docs/guvenlik.md` #32/#51, test ve süreç raporları. |
| Doğrulama | `composer test` JSON 413 test / 3030 doğrulama / 75 atlandı; `composer analiz` 309 dosya 0 hata; `composer stil` 309 dosya 0 hata; `php bin/kural-boz.php` 7/7, geri yüklemeden sonra 407 test geçti; `composer izlenebilirlik` 168 gereksinim, 361 test; vendor'suz canlı deneme: `/`, `/ara`, `/giris` 200. MySQL bu değişiklikten sonra koşulmadı (son ölçüm 390 test / 14.810 doğrulama / 2 atlanan, değişiklik öncesi). Parçalar gerçek MySQL'e yüklenmedi. |

**Kabul edilen**

- Oturum çerezinin mevcut sertleştirmesinin korunması (HttpOnly, `use_strict_mode`, `use_only_cookies`, Secure HTTPS'te) ve eksiklerin tamamlanması (SameSite ayardan, `headers_sent()` koruması, test): çerez zaten büyük oranda sertti; yalnızca eksik kapatıldı.
- `src/bootstrap.php` ile tek satırlık yükleme: 8 giriş noktasında yinelenen autoload kodunu önler; `vendor/` varsa Composer'ınki kullanılır.
- Parça sınırı 1.900.000 bayt ve INSERT sınırından bölme: phpMyAdmin 2 MB (2.097.152) sınırının altında kalır; test toplam INSERT ve satır sayısını orijinalle eşler.
- CSV'de her satırın `AvailabilityService::setCalendarRange()` ile yazılması ve hepsi-ya-hiç işlem: iş kuralı kopyalanmaz, sahiplik/geçmiş tarih/rezervasyonlu gece kuralları tek kaynaktan gelir.

**Değiştirilerek kabul edilen**

- Parçalardan `LOCK/UNLOCK TABLES` ve `DISABLE/ENABLE KEYS` çıkarıldı: bir tablo iki parçaya düşebildiği için güvenli değil; veri aynı, yalnızca yükleme hız ipucu eksik.
- `ornek-veri.sql` el yapımı `mysqldump` çıktısı olduğundan betik otomatik çağrılmadı, yalnızca `composer ornek-veri:bol` girdisi eklendi: üreten betik yok.
- `requireHttpUpload` değeri `PHP_SAPI !== 'cli'` yapıldı (`PhotoService` her zaman `true`): CLI'da HTTP yüklemesi olmadığı için testler geçici dosya verebilsin.

**Reddedilen**

- `SameSite=Strict`: e-postadaki parola sıfırlama bağlantısıyla dışarıdan gelişte oturum çerezi gönderilmez, kullanıcı oturumunu kaybeder; Lax çapraz site POST'ta çerezi yine göndermez.
- Yeni FR kodu açmak: CSV, FR-22 (takvim yönetimi) kapsamındadır; 47 FR sayısı ve izlenebilirlik tablosu değişmesin.
- `ornek-veri.sql`'i küçültmek: sentetik veri hacmi (~27,7 bin rezervasyon) ders şartı ve yönetici analizleri için gerekli; sorun parçalayarak çözüldü.

**Bilinen sınırlar:** her CSV satırı ayrı denetim kaydı yazar (en çok 1000); `bin/ornek-veri-bol.php` PHPCS'te satır uzunluğu uyarısı verebilir (hata değil).

### 15.12.2026 · Kaan Şahin · Claude Code (Opus 5.5 + Haiku/Sonnet alt ajanlar) · Proje geneli tutarlılık denetimi ve düzeltmeler

| Alan | İçerik |
| --- | --- |
| Amaç | Projeyi 10 boyutta (belge-kod uyumu, katman kuralları, koda gömülü sayılar vb.) taramak, doğrulanan bulguları düzeltmek. |
| İstem özeti | 10 boyut × Haiku bulucu (`basit-isci`) + boyut başına Haiku çürütücü (18 ajan). 12 bulgu doğrulandı, 6 bulgu çürütüldü/reddedildi. Düzeltmeler: belgeler için Haiku, kod için `gelistirici` (Sonnet). Ana oturum (Opus) diff'i okudu, kapıları çalıştırdı. |
| Çıktı | `src/Support/FileStore.php` (yeni), `MySqlDatabase::hasRows`, `ArchitectureTest`'e 2 yeni kural testi, `config/app.php`'e taşınan sayılar, belge düzeltmeleri; `docs/test-raporu.md` 11.5. |
| Doğrulama | `composer test` JSON 390 test / 2482 doğrulama / 75 atlandı; `composer analiz` 300 dosya hatasız; `composer stil` 0 hata; `composer izlenebilirlik` 168 gereksinim, 338 test; `php bin/kural-boz.php` 7/7, 384 test geri yüklemeden sonra geçti. MySQL testlerini kullanıcı yerelde koşacak (387 test sayısı 15.12 ölçümüdür). |

**Kabul edilen**

- 3 belge çelişkisinin düzeltilmesi (Haiku): çelişkiler dosyalardan doğrulandı, düşük risk.
- Container'daki SQL'in `MySqlDatabase::hasRows`'a taşınması: SQL yalnızca `src/Repository/MySql/` içinde olmalı (CLAUDE.md Bölüm 1, 4); `gelistirici` (Sonnet) yaptı.
- Service katmanındaki dosya G/Ç'sinin `FileStore`'a taşınması ve 2 `ArchitectureTest` testi: Service'in dosya sistemini çağırmaması kuralı (Bölüm 4); aynı ajan.
- Koda gömülü sayıların `config/app.php`'ye taşınması: sayısal ayarlar yalnızca config'de olmalı; `gelistirici` (Sonnet).

**Değiştirilerek kabul edilen**

- `asama2-teslim-dokumani.md` eski sayıları silinmedi, anlık görüntü notu eklendi: tarihsel teslim belgesi, mevcut içerik silinmez.
- Container SQL bulgusu "yüksek" raporlanmıştı, Opus "orta" saydı: yalnızca bağlantı/boş veri kontrolü, kullanıcı verisi içermiyor.

**Reddedilen**

- İade oranlarını config'e taşımak: `php bin/kural-boz.php` `iade-orani` deneyi metni birebir arıyor ve oranlar BR-17 gereği Strategy sınıflarındadır.

### 15.12.2026 · Kaan Şahin · Claude Code (Opus 5.5 + Sonnet/Haiku alt ajanlar) · Final güvenlik, belge denetimi ve sıfırdan kurulum

| Alan | İçerik |
| --- | --- |
| Amaç | Final teslimden önce güvenlik, belge tutarlılığı ve sıfırdan MySQL kurulumunu doğrulamak; belgelerdeki sayıları ölçümle eşitlemek. |
| İstem özeti | Dalga 1: 6 paralel alt ajan (Ajan1 `gelistirici` Sonnet güvenlik; Ajan2 `veritabani-uzmani` Sonnet aylık trend SQL; Ajan3 `basit-isci` Haiku Group etiketleri; Ajan4 `belge-yazici` Sonnet SRS; Ajan5 Haiku tasarım/veritabanı/CLAUDE.md; Ajan6 Haiku hata kayıtları ve gerekçe). Ana oturum (Opus) diff'i okudu ve testleri yeniden koşturdu. Dalga 2: Ajan7 `belge-yazici` Sonnet, Ajan8 Haiku (izlenebilirlik betikleri, süreç raporu, README, bu kayıt), Ajan9 `basit-isci` Haiku tarama. |
| Çıktı | Güvenlik düzeltmeleri (H-12 sıfırlama bağlantısı, H-13 hız sınırı, H-14 günlük döndürme ve uyarı); aylık trend SQL'i `ix_reservations_checkin` (006) indeksini kullanır; SRS v2.4 (FR-47, NFR-20, NFR-21); H-15–H-18 hata kayıtları; izlenebilirlik ve MySQL izlenebilirlik belgeleri `composer izlenebilirlik` / `composer test:mysql:izlenebilirlik` betikleriyle yeniden üretildi; süreç raporu ve README ölçümlerle eşitlendi. |
| Doğrulama | PHPStan seviye 6: 299 dosya, hata yok. PHPCS PSR-12: 299 dosya, 0 hata. JSON: 387 test, 2207 doğrulama, 75 atlandı, 0 başarısız. MySQL: 387 test, 14.535 doğrulama, 2 atlandı, 0 başarısız. Kural bozma: 7/7 deney yakalandı; geri yüklemeden sonra 381 test geçti. İzlenebilirlik: 168 gereksinim, 335 test; MySQL: 333 geçti, 2 atlandı, 8/8 VT kodunda test var. Sıfırdan kurulum (`composer migrate:fresh`): 21 tablo (ER'deki 20 tablo ve `schema_migrations`), 3 görünüm, 1 yordam, 3 tetikleyici, 1 olay, 6 migration; 655 kullanıcı, 88 ilan, 27.749 rezervasyon; aylık trend medyanı 147,3 ms. Canlı istekler: `/`, `/ara?konum=Antalya`, `/ilan/1`, `/giris` 200; eksik parametreli `/api/musaitlik` 422; güvenlik başlıkları (nosniff, DENY, same-origin) mevcut. CRLF sayısı 0. |

Kabul edilen:

- Ajan1 (`gelistirici`, Sonnet) güvenlik bulgularındaki kod düzeltmeleri. Gerekçe: her bulgu önce koda karşı doğrulandı, düzeltme testle kapatıldı; Opus diff incelemesinde kabul edildi.
- Ajan2 (`veritabani-uzmani`, Sonnet) aylık trend SQL'i. Gerekçe: EXPLAIN çıktısında `range` ve `Using index` görüldü, tam tablo taraması yok.
- Ajan3 (Haiku) test `#[Group]` etiketleri. Gerekçe: yalnızca etiket eklendi, davranış değişmedi; izlenebilirlik betiği etiketleri doğruladı.
- Ajan4 (`belge-yazici`, Sonnet) SRS v2.4. Gerekçe: mevcut kodlar yeniden numaralanmadı, yalnızca yeni FR/NFR eklendi; izlenebilirlik kodları bozulmadı.
- Ajan5 (Haiku) tasarım, veritabanı ve CLAUDE.md tutarlılığı. Gerekçe: ER diyagramına dokunulmadı (CLAUDE.md Bölüm 3 kuralı).
- Ajan6 (Haiku) hata kayıtları H-15–H-18 ve izlenebilirlik gerekçe metinleri. Gerekçe: kayıtlar 07.12 Chrome QA bulgularıyla eşleşiyor.

Değiştirilerek kabul edilen:

- CLAUDE.md Bölüm 8'deki "sonraki H-16" ifadesi yanlıştı, çünkü Ajan6 H-15–H-18 numaralarını kullanmıştı. Sıradaki numara H-19'dur; ayrı bir Haiku ajanıyla H-19 olarak doğrulandı, CLAUDE.md'nin diğer bölümleri değişmedi.
- İzlenebilirlik gerekçesindeki VT-08 satırında, bir test adının VT-08 altında listelenmesi düzeltildi. Gerekçe: `testReservationStatusTriggerRejectsLeavingFinalStates` tetikleyici denetimidir, transaction/kilit testi değildir; VT-02, FR-15, BR-12, NFR-20 altında kalır.
- Kural bozma paydası `/352` yerine `/381` yazıldı. Gerekçe: `docs/kural-bozma-deneyi.md` bozulmadan önce 381 test geçtiğini kaydediyor.

Reddedilen:

- Ajan1'in önerdiği `base_url` ayarı (sıfırlama bağlantısını Host başlığına karşı korumak için). Gerekçe: #23 açığı zaten kapalıydı; `AuthController` sıfırlama bağlantısını Host başlığından değil `Settings::appUrl()` üzerinden (`config` `app_url`, `EVOTEL_APP_URL`) üretir (`src/Controller/AuthController.php` satır 27 ve 140). İkinci bir ayar yinelenme olurdu. Opus kodda teyit etti; `PasswordResetWebTest::testForgedHostHeaderDoesNotPoisonTheResetLink` (FR-04, NFR-14) bunu sınar.
- Yapılmadı (öneri olarak reddedilmedi): tasarım Bölüm 9 matrisine UC-06–UC-11 sütunlarının uydurulması (kaynakta karşılığı olmadığı için) ve FR-47 grafik koordinatının tahmini.

### 15.12.2026 · Kaan Şahin · Claude Code (ana oturum Claude Opus 5.5; doğrulama ve düzeltme `gelistirici` Sonnet 5.5) · Güvenlik turu denetim bulgularının doğrulanması (H-12 – H-14)

| Alan | İçerik |
| --- | --- |
| Amaç | Güvenlik eksikleri turundan sonra gelen bağımsız denetim (13 bulgu) ve kalite kapısı raporundaki her bulguyu koda karşı doğrulamak; gerçek olanları önce testle, sonra düzeltmeyle kapatmak; yanlış pozitifleri gerekçesiyle reddetmek. |
| İstem özeti | Her bulgu için uygulandı/reddedildi kararı, belgelerin (guvenlik, hata-kayitlari, test-raporu, ai-gunlugu) güncellenmesi, ardından izlenebilirlik, MySQL izlenebilirlik, analiz ve stil kapıları. |
| Çıktı | `Settings::normalizeOrigin` (app_url yalnızca köken), `RateLimiter` HMAC + IPv6 /64, `FileRateLimitStore` (kilit dosyası, `.tmp`+`rename`, kova tavanı `hiz_siniri_kova_tavan`, `purge`, `tuz.key`), `bin/gorev.php` purge, `Logger::rotate` sırası, `LogAlertState::exclusive`, yeni/yeniden adlandırılan testler, belgeler. |
| Doğrulama | Komut çıktıları bu turun raporunda; son sayılar `docs/test-raporu.md` ve ana oturum koşusundadır. |

Denetim bulguları ve kararlar:

- Kabul edilen: #1 `app_url` WAMP gerilemesi. Gerekçe: `app_url` varsayılanı `:8000` iken `View::url` basePath ekliyordu; yol iki kez çıkabiliyordu. `Settings` artık yalnızca kökeni alır, README ve `yerel.ornek.php` WAMP için `http://localhost` yazar; `SettingsTest::testAppUrlKeepsOnlyTheOriginAndFallsBackWhenInvalid`.
- Kabul edilen: #2 tuzsuz SHA-256 takma adlandırmadır. Gerekçe: IPv4 uzayı 2^32; HMAC-SHA256 ve `tuz.key` eklendi, belgelerde "takma adlı, hâlâ kişisel veri" yazıldı; istek gelmeyen kovalar için `purge()` ve `bin/gorev.php`. Testler: `testKeyIsSaltedHmacNotPlainSha256`, `testPurgeRemovesExpiredCountersEvenWithoutNewRequests`.
- Kabul edilen: #3 IPv6 atlatma, tek kilitte O(n), yarım yazım. Gerekçe: /64 indirgemesi, kova tavanı (config), `.tmp`+`rename()` ve ayrı `.lock` dosyası; `testIpv6AddressesInTheSame64PrefixShareOneCounter`, `testBucketEntryCountIsCappedAndAtomicWriteLeavesNoTempFile`. Not: tek kilit yine de vardır, belgelerde sınırlama olarak yazıldı.
- Kabul edilen: #4 test adı iddiayla uyuşmuyordu. `testApiRequestsGetJsonRetryAfterAnswer` → `testUnlimitedApiPathIsNotCounted`; rapor ve tasarım cümlesi düzeltildi (`/api/` altında sınırlı yol yok). Reddedilen alt öneri: `RATE_LIMITED_POSTS`'u yalnızca test için genişletmek (üretim koduna test kancası eklenmez).
- Kabul edilen: #5 PR bağlantısı. Gerekçe: PR açılmadı; H-12 – H-14 durumu "PR bekleniyor (#98 planlandı)" yapıldı.
- Kabul edilen: #6 döndürme sırası. Gerekçe: Windows'ta açık dosya `rename`'i başarısız olabilir ve zincir kaymış olurdu; artık önce `app.log` kenara alınır, başarısızsa zincire dokunulmaz (`testFailedRotationDoesNotShiftOrDeleteOlderFiles`). Reddedilen alt öneri: çok süreçli eşzamanlı yazım testi (tek `.lock` kodla garanti; süreç testi bu tur kapsamı dışı, sınırlama olarak kaldı).
- Kabul edilen: #7 uyarı denetimi kilitsizdi. `LogAlertState::exclusive` ile `check()` tek kilit altında. Pencere sınırı (aynı saniye) pratikte önemsiz, değiştirilmedi.
- Reddedilen: #8 katman sapması. Gerekçe: `RateLimitStoreInterface` ve `LogAlertState` dosya G/Ç yapar ama `ArchitectureTest` geçer ve sapma `tasarim.md` 12.8'de gerekçesiyle yazılıdır; CLAUDE.md'ye istisna eklemek ana oturumun/kullanıcının kararıdır (ana oturuma bildirildi).
- Reddedilen: #9 gömülü varsayılanlar. Gerekçe: `Settings` varsayılanları projedeki kalıba uyar ve `SettingsTest` config eşleşmesini denetler; `AuthController`/`Logger` yapıcı varsayılanları yalnızca testlerde doğrudan kurulum içindir, çalışma yolunda değerler hep `config/app.php`'den gelir. Yeni tavan ayarı config'e eklendi.
- Kabul edilen: #10 `mkdir` izni 0775 yapıldı (yeniden yazılan depoda).
- Kabul edilen: #11 H-numarası: `hata-kayitlari.md` "sıradaki H-15" yapıldı. CLAUDE.md §8'deki eski "sonraki H-11" ifadesi kural dosyası olduğu için değiştirilmedi, ana oturuma bildirildi.
- Kabul edilen: #12 bu kayıt ayrı başlık ve tablo olarak eklendi; yanılgılar aşağıdaki tabloya da yazıldı.
- Reddedilen: #13 NFR-15 bağlantısı. Gerekçe: #23 madde numarası güvenlik listesinin OWASP A05/A07 eşlemesidir; FR-04 de aynı satırda bağlıdır, önemsiz.

### 15.12.2026 · Kaan Şahin · Claude Code (Opus 5.5) · SRS v2.4, tasarım ve raporlar

| Alan | İçerik |
| --- | --- |
| Amaç | PR #97'de eklenen MySQL nesnelerinin, yönetici analizlerinin ve örnek veri tekrarlanabilirliğinin gereksinim, tasarım, izlenebilirlik, test ve güvenlik belgelerine yansıtılması; ders teslim paketinin (kök, kod, veritabanı, belgeler, testler) README'de gösterilmesi. |
| İstem özeti | Üç yeni SRS kodu (FR-47 gelişmiş yönetici analizleri, NFR-20 veritabanı düzeyinde bütünlük savunması ve nesneleri, NFR-21 örnek verinin tekrarlanabilirliği) ve ER'ye dokunmama kuralı verildi; ajanlara ayrı dosya kümeleri atandı. Süreç raporu Bölüm 10, bu kayıt ve README "Paket düzeni" tablosu istendi. |
| Çıktı | `docs/srs.md` v2.4 (FR-47, NFR-20, NFR-21; mevcut kodlar aynı), `docs/tasarim.md` bölüm 14, `tests/izlenebilirlik/` (gerekçe kaynakları: `gerekce-fr.php`, `gerekce-nfr-br.php`, `gerekce-ac-uc-cs-t-vt.php`) ve bunları kullanan `bin/izlenebilirlik.php` / `bin/izlenebilirlik-mysql.php`, yeniden üretilen `docs/izlenebilirlik.md`, `docs/izlenebilirlik-mysql.md`, `docs/kural-bozma-deneyi.md`, `docs/test-raporu.md`, `docs/guvenlik.md` (kontrol listesi, 15.12 canlı deneme, 15 bilinen sınırlama), `docs/surec-raporu.md` Bölüm 10, `README.md` (Paket düzeni tablosu, belge bağlantıları, güncel test sayıları). |
| Alt ajan kullanımı | `belge-yazici` (sonnet): SRS, tasarım bölüm 14, test raporu, süreç raporu. `gelistirici` (sonnet): izlenebilirlik üreteci ve üç gerekçe ajanı (her biri ayrı gerekçe dosyası), güvenlik kontrol listesi ve canlı deneme. `test-dogrulayici` (sonnet): kalite kapıları, kapsam ve kural bozma ölçümü (`test-kanit` dosyası). Bağımsız denetçi: belgelerdeki dosya, komut ve sayıları kodla karşılaştırdı (denetçinin modeli kayıt altına alınmadı; bilinmeyen model uydurulmadı). Denetim bulguları ayrı bir düzeltme turunda uygulandı: üreteç başlığı v2.4, testsiz kodlarda gerekçe, CRLF → LF, guvenlik.md SRS kodları, PR doğrulaması ve NFR-21 ölçüt (4) boşluğunun belgelenmesi; reddedilen bulgular aşağıda. Ana oturum (Opus 5.5): planlama, diff incelemesi, README ve bu kayıt. |
| Doğrulama | Test kanıtı (15.12.2026): `composer test` JSON 358 test / 2102 doğrulama / 74 atlandı / 0 başarısız; MySQL 358 test / 14.430 doğrulama / 1 atlandı / 0 başarısız; PHPStan ve PHPCS 290 dosyada 0 hata; T-05 (1 başarı, 49 çakışma) iki depoda geçti; kural bozma 7/7; çekirdek servis kapsamı hepsi ≥ %90 (tüm kod %79,25). İzlenebilirlik: 162 gereksinim, 306 test metodu, gerekçesiz kod uyarısı yok; FR 47/47, NFR 20/21 (NFR-07 testsiz), AC 31/32 (AC-10 testsiz). Ölçümler ayrı test veritabanında yapıldı, `evotel` veritabanına dokunulmadı ve test veritabanı silindi. Üretim kodu değişmedi; yalnızca 8 test dosyasına `#[Group('FR-47' / 'NFR-20' / 'NFR-21')]` öznitelikleri eklendi (FR/NFR kapsamı bunlara dayanır). README'deki dosya, komut ve sayılar depoyla karşılaştırıldı. |

**Ek tur (15.12.2026): NFR-21 ölçüt (4) boşluğunun testle kapatılması.** Alt ajanlar: `gelistirici` (sonnet) `ornek-veri.sql` eşdeğerlik testini (`SampleDataDumpEquivalenceTest`), ikinci bir `gelistirici` (sonnet) durum kapsamı denetimini yazdı; `belge-yazici` (sonnet) bu turun belge güncellemesini (SRS NFR-21 kartı ve Ek B, test raporu Bölüm 1, 12, 13, 14, süreç raporu, README, izlenebilirlik gerekçe kaynakları, bu kayıt) yaptı. Sonuç: yavaş test `composer test:mysql:yavas` ile OK (1 test, 6 doğrulama, 03:45, 276 MB); normal `composer test` ve `composer test:mysql` bu testi atlar. Tam MySQL takımı bu testten önce koşuldu: 358 test, 14.430 doğrulama, 1 atlandı, 0 hata.

- Kabul edilen: eşdeğerlik testinin tam hacimde, dondurulmuş üretim günü saatiyle çalışması ve yalnızca `EVOTEL_TEST_SLOW=1` ile koşması. Gerekçe: `ornek-veri.sql` başlığındaki güne dondurulunca iki yol karşılaştırılabilir; 4 dakikalık test her koşuyu yavaşlatmaz.
- Değiştirilerek kabul edilen: durum kapsamı denetimi (ölçüt 4). Bir alt ajan bunu küçük hacimli testte (6 ilan) denedi; taslak/pasif ilan, pasif birim ve çözüldü/reddedildi şikâyet çıkmadığı için test kırmızı çıktı. Ana oturum denetimi tam hacimli teste taşıdı. Gerekçe: küçük hacim bu değerleri üretmez, veriyi testi geçirmek için değiştirmek yanlış olurdu.
- Değiştirilerek kabul edilen: ödeme durumu `beklemede` ölçütte bilinçli istisna olarak belgelendi (SRS NFR-21, test raporu Bölüm 14). Gerekçe: simüle ödeme eşzamanlı sonuçlanır, kaynak kodda `PaymentStatus::Beklemede` hiç yazılmaz; örnek veride üretmek uygulamanın asla oluşturmadığı kayıt uydurmak olurdu.
- Reddedilen: örnek veriye `beklemede` ödeme eklemek. Gerekçe: yukarıdaki istisna; gerçek bir ödeme sağlayıcısı eklendiğinde ele alınır.
- Doğrulama notu: bu turda ana oturum sayıları ve komutları çalıştırarak doğruladı; yeni testle MySQL normal koşuda atlanan sayısı bir artar, ama bu koşunun sayısı bu kayıtta ölçülmüş değer olarak yazılmadı.

**Güvenlik eksikleri turu (15.12.2026).** `docs/guvenlik.md` denetiminde ❌ kalan üç madde (#23 Host başlığı, #29 genel hız sınırı, #48 günlük döndürme ve uyarı) için kullanıcı "Üçünü de kapat" kararını verdi. Alt ajanlar: üç `gelistirici` (sonnet) paralel, her biri ayrı madde ve ayrı dosya kümesiyle (`host`: `AuthController`, `Settings`, `PasswordResetWebTest`; `hiz`: `RateLimiter`, `FileRateLimitStore`, `Kernel`, `RateLimitTest`; `gunluk`: `Logger`, `LogAlertService`, `bin/gorev.php`, `LogRotationAndAlertTest`); `Settings`, `config/app.php`, `Container` ve `SettingsTest` ortak dosyalardır, her ajan yalnızca küçük, yerel ekleme yaptı. `belge-yazici` (sonnet): bu turun belge güncellemesi (guvenlik.md, hata-kayitlari.md H-12 – H-14, SRS, tasarım 12.8, test raporu, README, süreç raporu, bu kayıt, izlenebilirlik gerekçe dosyaları); geliştirici raporlarını koda karşı okuyarak yazdı. `test-dogrulayici` (sonnet) ve bağımsız denetçi: bu kayıt yazılırken henüz çalışmamıştı; sonuçları ayrı bir güncellemede eklenecek, bu satırda sonuç iddiası yoktur. Geliştiricilerin bildirdiği JSON koşusu (373 test, 75 atlandı, hata yok) ve `composer stil` (299/299) ana oturumca bu kayıt için yeniden çalıştırılmadı; ana oturum diff'i ve denetim sonucunu inceleyip kararını bu kayda ayrıca yazacaktır.

- Kabul edilen: sıfırlama adresinin yapılandırmadaki `app_url` değerinden alınması (`EVOTEL_APP_URL`). Gerekçe: adres tek ve sabit olduğundan `Host` başlığını doğrulamaya gerek kalmaz; hesap yalnızca birleştirmedir, Service'e dokunulmadı.
- Kabul edilen: hız sınırı için IP'nin yalnızca `REMOTE_ADDR`'dan okunması ve depoda IP'nin özetinin tutulması (sonradan tuzsuz SHA-256 yerine HMAC-SHA256 yapıldı, bkz. aşağıdaki denetim kaydı). Gerekçe: `X-Forwarded-For` istemci tarafından sahteleştirilebilir, ham IP kişisel veridir.
- Kabul edilen: hız sınırı sayaçlarının `storage/ratelimit/` dosyalarında tutulması, sınırın depo yazılamazsa sessizce atlanmak yerine 503 vermesi. Gerekçe: ER bağlayıcıdır (tablo eklenemez); sessiz atlama sınırı etkisiz kılardı.
- Kabul edilen: `hiz` ajanının kendine ayrılan dosyalar dışında `.gitignore`'a `/storage/ratelimit/` satırını eklemesi. Gerekçe: sayaçlar git'e girmemeli; değişiklik tek satırdır.
- Değiştirilerek kabul edilen: hız sınırı deposunun `src/Repository/` yerine `src/Support/` altına konması. Gerekçe: `ArchitectureTest` oradaki her arayüz için Json ve MySql uygulaması ister; bu depo iki kipte de aynı dosya deposudur.
- Değiştirilerek kabul edilen: günlük uyarısının son gönderim zamanının tabloda değil `storage/logs/uyari-durumu.txt` dosyasında tutulması. Gerekçe: ER'ye tablo eklenemez; aynı pencerede ikinci bildirimi önlemek için küçük bir durum dosyası yeterlidir.
- Reddedilen: `allowed_hosts` beyaz listesi. Gerekçe: sabit `app_url` ile gereksizdir.
- Reddedilen: hız sınırında `X-Forwarded-For` okunması. Gerekçe: sahteleştirilebilir; sınırlama ters vekil arkasında tüm isteklerin tek IP görünmesi olarak belgelendi.
- Reddedilen: `login_attempts` tablosunu genişletmek ya da yeni tablo eklemek. Gerekçe: ER bağlayıcı, tablolar değişmez.
- Doğrulanmayan iddialar: `Host` ve günlük düzeltmelerinin geri alınınca testlerin kırıldığı denenmedi (geliştirici bildirdi); hız sınırı için geliştirici `Kernel`'deki `hit` çağrısını devre dışı bırakınca 6 testin kırıldığını bildirdi, belge yazarı bunu yeniden çalıştırmadı.

Önceki turda ders şablonuna göre paket düzeni için başlatılan iş akışı kullanıcı tarafından durduruldu; yarım kalan deneme veritabanı ve geçici sunucu temizlendi. Düzen bu turda dosya taşımadan, README'deki tabloyla uygulandı.

**Kabul edilen**

- Yeni gereksinimlerin mevcut numaraların sonuna eklenmesi (FR-47, NFR-20, NFR-21). Gerekçe: izlenebilirlik tablosu ve testlerdeki `#[Group('FR-18')]` gibi kodlar eskisi gibi çalışır; toplam 47 FR ve 21 NFR.
- Gerekçelerin `tests/izlenebilirlik/` kaynak dosyalarında tutulması ve `docs/izlenebilirlik.md`'nin üreteçten çıkması. Gerekçe: CLAUDE.md "izlenebilirlik.md elle düzenlenmez"; böylece tablo her çalıştırmada aynı kaynaktan yeniden üretilir.
- Güvenlik listesinde sınırlamaların (hız sınırı yok, başlıklar eksik vb.) gizlenmeden "Bilinen sınırlamalar" altında yazılması. Gerekçe: iddia kodla doğrulanabilir olmalı; "doğrulanmadı" denen madde (oturum sunucu ömrü) öyle bırakıldı.
- Kapsam ve test sayılarının `composer` çıktılarından alınması. Gerekçe: belgeler ölçüm yapılmış sayıyı yazar, hatıradan değil.

**Değiştirilerek kabul edilen**

- `docs/izlenebilirlik.md` üreteç başlığındaki "SRS v2.3" ifadesi, üretilen dosya elle düzeltilmeyip üreteç metni (`bin/izlenebilirlik.php`) düzeltilerek ve dosya yeniden üretilerek "SRS v2.4" yapıldı (bağımsız denetim bulgusu). Gerekçe: üretilen dosyayı elle düzeltmek bir sonraki çalıştırmada kaybolur.
- README'nin "Testler ve kod kalitesi" paragrafında eski kapsam ölçümü (13.11, yalnızca 4 servis) yerine 15.12 ölçümü yazıldı; "tüm kod %79,25" de belirtildi. Gerekçe: yalnızca çekirdek servislerin ≥ %90 olması şartı vardır, toplam oranı gizlemek yanıltıcı olurdu.
- Süreç raporunda PR #92 – #95 numaraları başta "doğrulanamadı" diye işaretlenmişti; bağımsız denetim bunları `git log --merges` birleştirme commit'leriyle doğruladı ve çekince kaldırıldı. Gerekçe: dal adları ve saatler git kaydında birebir görünür.

**Reddedilen**

- Var olan SRS kodlarını yeniden numaralamak. Gerekçe: testlerdeki grup etiketleri, izlenebilirlik tablosu ve GitHub issue'ları eski kodlara bağlı; numara kayarsa izlenebilirlik bozulur.
- `docs/izlenebilirlik.md`'yi elle yazmak. Gerekçe: CLAUDE.md bu dosyanın `composer izlenebilirlik` ile üretildiğini söyler; gerekçeler kaynak dosyalarda tutulur.
- ER diyagramına yeni tablo eklemek (ör. analiz sonuçları veya denetim için). Gerekçe: ER diyagramı bağlayıcıdır; analizler mevcut tablolardan sorgu ile üretilir, görünümler ve yordam tablo sayısını değiştirmez (20 tablo).
- Süreç raporunda diğer üyelere bu tur için katkı yazmak. Gerekçe: yerel git kaydında yalnızca Kaan Şahin'in commit'leri görülüyor; uydurma katkı yazılmadı.

### 15.12.2026 · Kaan Şahin · Claude Code (Opus 5.5) · MySQL geliştirme: SQL nesneleri, analiz raporları, veri hacmi

| Alan | İçerik |
| --- | --- |
| Amaç | Kullanıcı veritabanı çalışmasını "çok az" buldu. Ölçüm: 20 tablo ve yaklaşık 100 bin satır vardı; görünüm, saklı yordam, tetikleyici ve olay yoktu. Kullanıcı üç yön seçti: gelişmiş SQL nesneleri, yönetici analiz raporları, daha büyük ve gerçekçi veri hacmi. ER'ye yeni tablo eklenmesi seçilmedi. |
| İstem özeti | (1) `005_gelismis.sql`: 3 görünüm, 1 saklı yordam, 3 tetikleyici, 1 olay; `Migrator` DELIMITER desteği. (2) Yönetici rapor ekranında 4 analiz (şehir performansı `RANK`, aylık trend `LAG`, iptal/ret oranı, müşteri segmenti `NTILE`), SQL'leri `database/sorgular/analiz-*.sql`, eşikleri `config/app.php` `analiz_*`. (3) Veri hacmi: 3 yıllık geçmiş (`demo_gecmis_gun` 1095, `demo_gelecek_gun` 180), 80 ek ilan, 600 ek müşteri, 40 ek ilan sahibi, 30 şehir, ilanların zamanla yayına girmesi, mevsimsellik. (4) `006_analiz_indeksleri.sql`. |
| Çıktı | `database/migrations/005_gelismis.sql`, `006_analiz_indeksleri.sql`; `database/sorgular/analiz-*.sql` (4 dosya); `src/Service/AnalyticsService.php`, `AnalyticsRepositoryInterface`, `JsonAnalyticsRepository`, `MySqlAnalyticsRepository`, `views/reports/analiz.php`; `Migrator`, `SyntheticDataSeeder`, `bin/migrate.php`, `bin/seed.php`, `config/app.php` (`seed_memory_limit` 1G); `database/schema.sql`, `ornek-veri.sql` (yaklaşık 32 MB); yeni testler (`MySqlAdvancedObjectsTest`, `MigratorSplitTest`, `MySqlAnalyticsTest`, `AnalyticsRepositoryTest`, `AnalyticsServiceTest`, `AnalyticsWebTest`); `docs/veritabani.md` bölüm 8; README ve CLAUDE.md güncellemeleri. Sonuç: 20 tablo + 3 görünüm + 1 yordam + 3 tetikleyici + 1 olay; 655 kullanıcı, 88 ilan, 280 birim, 27.749 rezervasyon, 28.196 ödeme, 75.354 denetim kaydı. |
| Alt ajan kullanımı | A `veritabani-uzmani` (sonnet): SQL nesneleri (005). B `gelistirici` (sonnet): analiz raporları; API bağlantı hatasıyla yarıda kaldı, ikinci bir `gelistirici` işi tamamladı. C `gelistirici` (sonnet): veri hacmi (seeder). Bağımsız inceleyici (opus): tüm değişiklikleri okudu. `test-dogrulayici` (sonnet): test, analiz ve stil kapıları. F1 ve F2 düzeltme ajanları (sonnet): inceleme bulgularının giderilmesi, 006 indeksi ve EXPLAIN ölçümü. Üretim ajanı: `ornek-veri.sql` yeniden üretimi ve istatistikler. `belge-yazici` (sonnet): belgeler. |
| Doğrulama | `composer test` (JSON) 358 test OK, 74 atlandı; MySQL tam paket 358 test, 14.427 doğrulama, 1 atlandı, hata yok; `composer analiz` ve `composer stil` 0 hata. `composer migrate:fresh` 206 sn; `php -d memory_limit=128M bin/migrate.php --fresh --seed` 211 sn, tepe bellek 44 MB. Tutarlılık denetimi 0 ihlal. `schema.sql` + `ornek-veri.sql` ayrı veritabanına aktarılınca satır sayıları ve rezervasyon parmak izi `migrate:fresh` ile aynı. Analiz sonuçları JSON ve MySQL depolarında eşitlik testleriyle karşılaştırıldı. EXPLAIN: 006 sonrası müşteri segmenti ve iptal/ret `reservations` satırı 26.863'ten 726'ya indi; aylık trend yavaşladı (138 → 213 ms), `docs/veritabani.md` 8.6'da yazılı. |

**Kabul edilen**

- İlan silme tetikleyicisinin `foreign_key_checks` ölçütü. Gerekçe: yedek geri yükleme ve test boşaltma `foreign_key_checks = 0` ile çalıştığı için bozulmaz. Ancak "son savunma" değil "kazara silme koruması" olarak adlandırıldı; `CASCADE` ve ayar kapalıyken atlanabildiği açıkça yazıldı.
- `payments` için tetikleyici eklenmemesi. Gerekçe: `refund_amount` sınırı `ck_payments_money` CHECK kısıtıyla zaten korunuyor.
- Olayın rezervasyonlara dokunmaması (yalnızca eski jeton ve kilit satırlarını siler). Gerekçe: denetim kaydı, bildirim ve iade uygulamadadır; `php bin/gorev.php` yapar.
- JSON ve MySQL analiz depolarının eşitlik testleri. Gerekçe: iki depo aynı sonucu vermezse biri sessizce yanlış olur.

**Değiştirilerek kabul edilen**

- Analiz eşikleri (en az rezervasyon, ilk N, trend ay sayısı) koda gömülmüştü; `config/app.php` `analiz_*` anahtarlarına taşındı. Gerekçe: CLAUDE.md Bölüm 4, sayısal ayarlar yalnızca config'de.
- Şehir gruplaması ikili (büyük/küçük harf ve aksan duyarlı) karşılaştırmaya alındı. Gerekçe: JSON deposuyla aynı sonucu vermesi.
- Taslak ilanların filtresi iki depoda tutarlı hâle getirildi. Gerekçe: şehir net gelirleri toplamı rapor toplamıyla eşleşmeli.
- Seeder bellek sınırı koda gömülüyken `seed_memory_limit` ayarına taşındı; `bin/migrate.php` ve `bin/seed.php` bunu kendileri uygular. Gerekçe: varsayılan 128M'de tam hacim çöküyordu; birimler 20'şerlik parçalarla okunarak tepe bellek 44 MB'a indi, parmak izi değişmedi.
- Seeder'da `launchDay` sınırı (`max(launchDay, redrawn)`) eklendi. Gerekçe: bir ilan yayına girmeden önce rezervasyon alamaz; rastgele sayı tüketimi değişmediği için veri aynı kaldı.
- Olay test veritabanında kapatıldı (`AppTestCase::disableCleanupEvent()`). Gerekçe: testler `FrozenClock` ile eski tarihli jeton yazar; olay gerçek saatle çalışırsa siler.
- `Migrator` sınırlamaları (DELIMITER bölücüsünün neleri tanıdığı) `docs/veritabani.md`'de belgelendi. Gerekçe: bölücü SQL ayrıştırıcı değildir.

**Reddedilen**

- ER'ye yeni tablo. Gerekçe: kullanıcı bu yönü seçmedi; ER diyagramı bağlayıcı.
- Rezervasyon durumlarını değiştiren `EVENT`. Gerekçe: denetim kaydı, bildirim ve iade uygulamada yapılır; olay bunları atlardı.
- Son durumlarda tüm `UPDATE`'leri reddeden tetikleyici. Gerekçe: uygulama iptal/iade alanlarını durum geçişiyle birlikte yazar; aynı durumda kalan güncellemeye bilinçli izin verildi.
- Seeder'daki üretim sabitlerini (mevsimsellik tablosu) `config/app.php`'ye taşımak. Gerekçe: bunlar üretim verisinin parçasıdır, iş ayarı değildir; değişirse parmak izi değişir.

### 15.12.2026 · Kaan Şahin · Claude Code (Opus 5.5) · README kurulum açıklaması ve saat bağımlı örnek veri hatası (H-11)

| Alan | İçerik |
| --- | --- |
| Amaç | Ders şartı: README'de ortam ve sürümler, bağımlılık kurulumu, veritabanı ayarları, şema ve örnek veri yükleme, başlatma, demo hesaplar ve testlerin anlatılması; gerçek parola yerine doldurulabilir ayar örneği (`config/yerel.ornek.php`). |
| İstem özeti | README kurulum bölümünün ders şartına göre tamamlanması ve temiz klonda harfiyen izlenerek denenmesi; denemede çıkan sorunların düzeltilmesi. |
| Çıktı | `README.md` kurulum bölümü (gereksinim tablosu, adımlar, PowerShell notu), `config/yerel.ornek.php` (aktif kısım yalnızca `db`; `storage` ve SMTP yorumda), `src/Seed/SyntheticDataSeeder.php` düzeltmesi, `tests/Integration/SyntheticDataSeederTest.php::testSeedResultDoesNotDependOnTheTimeOfDay`, `tests/Unit/Support/SettingsTest.php` güncellemesi, `docs/hata-kayitlari.md` H-11. |
| Alt ajan kullanımı | `gelistirici` (sonnet): README + `yerel.ornek.php` ilk düzenleme, H-11 düzeltmesi + test + SettingsTest. `test-dogrulayici` (sonnet): temiz klonda README'yi harfiyen izleyerek kurulum (ayrı `evotel_kurulum` veritabanı, `yerel.php` ile) ve giriş denemeleri. Genel amaçlı bağımsız denetçi. `belge-yazici` (sonnet): README düzeltmeleri. `veritabani-uzmani` (sonnet): tam hacimde 4 saat ölçümü. |
| Doğrulama | Temiz klon kurulumu README adımlarıyla yapıldı, demo hesaplarla giriş denendi. Saat testi eski kodla kırıldı (624 → 578), düzeltmeyle geçti. Tam hacimde 4 saatte parmak izi aynı; mevcut `ornek-veri.sql` aynı parmak izini verdi. Sonuçlar PR açıklamasında. |

**Kabul edilen**

- Gereksinim tablosu: denenmiş sürümler PHP 8.3.28, Composer 2.10.3, MySQL 8.4.7; MariaDB iddiası yazılmadı. Gerekçe: denenmedi.
- `yerel.ornek.php` aktif kısmının yalnızca `db` olması, SMTP'nin yorumda kalması. Gerekçe: dosya kopyalanınca posta gerçek SMTP'ye geçmesin; dosyada gerçek parola yok.
- H-11'in gün sınırına bağlanarak düzeltilmesi. Gerekçe: koşulsuz çekim tüm veriyi kaydırırdı; bu yol mevcut dökümü korudu ve doğrulandı.
- `SettingsTest`'in `yerel.php`'yi hesaba katması. Gerekçe: atlamak yerine kuralı doğrulamaya devam eder.

**Değiştirilerek kabul edilen**

- Belge ajanının "komut ve SQL yolu aynı veriyi verir" cümlesi "döküm alındığı gün" diye daraltıldı ve SQL dökümünün sabit tarihli olduğu yazıldı. Gerekçe: döküm 15.12.2026'ya sabit.
- İlk ajan "Testler `yerel.php`'yi okumaz" yazmıştı; denetim `SettingsTest`'in okuduğunu buldu, metin düzeltildi.
- Ajanın `yerel.ornek.php` dosyasında `'storage' => 'mysql'` satırı aktifti; ana oturum yoruma aldı. Gerekçe: `yerel.php` ortam değişkenlerinin üstüne yazdığı için dosyayı kopyalayan biri README'deki `EVOTEL_STORAGE=json` yolunu kullanamazdı (kopyalanmış dosyayla `EVOTEL_STORAGE=json` denenip doğrulandı).
- Ajanın komut satırı örneği `bash` bloğunda Windows ters eğik çizgili yol kullanıyordu (Git Bash'te çalışmaz); ana oturum `mysql -u root --default-character-set=utf8mb4 < …` biçimine ve WAMP için `/c/wamp64/...` yoluna çevirdi.
- PowerShell `cmd /c` notu ajanın kendi eklemesiydi; PowerShell'de `<` yönlendirmesi gerçekten çalışmadığı için tutuldu.

**Reddedilen**

- Kullanıcının `evotel` veritabanında deneme yapmak. Gerekçe: ayrı `evotel_kurulum` / `evotel_saat` kullanıldı ve silindi.
- `ornek-veri.sql`'i yeniden üretmek. Gerekçe: parmak izi aynı çıktı; gereksiz büyük diff.
- MariaDB uyumluluk iddiası. Gerekçe: denenmedi.

### 15.12.2026 · Kaan Şahin · Claude Code (ana oturum Claude Opus 5.5; inceleme iş akışı 4 alt ajan, Claude Opus) · Örnek veri senaryo kapsamı ve tekrarlanabilirlik

| Alan | İçerik |
| --- | --- |
| Amaç | Teslim maddesinin ("temel iş akışlarını, kullanıcı rollerini ve projeye özgü senaryoları gösteren örnek veri; kurulum açıklamasından tekrarlanabilir yükleme") karşılandığını ölçmek ve eksikleri tamamlamak. |
| İstem özeti | "Bu var mı?" |
| Çıktı | Ölçüm: her rol ve her ENUM değeri için sayım (README kurulum komutuyla iki kez sıfırdan kurulum + `schema.sql`/`ornek-veri.sql` içe aktarma; üçü birebir aynı). Bulunan boşluklar: kaldırılmış ilan yok, başarısız ödeme yok, denetim kaydında yalnızca durum geçişleri. `SyntheticDataSeeder::seedScenarioHistory()` (rastgele sayı tüketmez, önceki veri aynı kalır): yöneticinin hesap kısıtlama / yorum denetimi / şikâyet güncelleme kayıtları (uygulamadaki eylem adlarıyla), şikâyet sahibine bildirim, başarısız ve yeniden denenmiş ödemeler, gerçek `PropertyService::removeByAdmin` ile ilan kaldırma (58 rezervasyon %100 iadeyle iptal). Yeni test `testRolesAndAdminAndPaymentScenariosAreRepresented`; README "Senaryo rehberi"; `ornek-veri.sql` yeniden üretildi. Tarayıcı denemesinde fark edilen eski alt bilgi metni ("Aşama 2 prototip: veriler JSON dosyalarında", MySQL varsayılanken yanıltıcı) `views/layout.php`'den çıkarıldı. |
| Alt ajan kullanımı | `Workflow` ile 2 inceleyici (doğruluk, test kalitesi) + 2 doğrulayıcı (bulguları çürütmeye çalışan); kod değiştirmediler. |
| Doğrulama | Yeni test, senaryo adımı kapatılınca ve kısıtlama tarihi eski hâline getirilince kırıldı (iki ayrı mutasyon). Üç kurulumun kapsam sayımları birebir aynı. `composer test`, `composer test:mysql`, PHPStan ve PHPCS sonuçları PR açıklamasında. |

**Kabul edilen (inceleme bulguları, doğrulayıcıların da gerçek dediği)**

- Kısıtlama tarihi, müşterinin son işleminden (rezervasyon, kendi iptali, yorum, şikâyet) sonraya alındı. Gerekçe: kısıtlı hesap giriş yapamaz (`AuthService`); eski hâlde 2025'te kısıtlanan hesap 2026'da rezervasyon yapıyor görünüyordu. Teste sıra denetimi eklendi.
- Kaldırılacak ilan, bugün girişi olan engelleyen rezervasyonu olmayan ilanlardan seçiliyor. Gerekçe: `cancelFutureReservationsOfProperty` giriş günündeki rezervasyonu da iptal eder; bu BR-17 (giriş günü iptal yok) testini rastlantıya bağlı kırabilirdi.
- Küçük hacimde de en az bir gizlenmiş yorum ve "Yeni" dışında bir şikâyet garanti edildi; yönetici hesabı yoksa sessizce atlamak yerine hata verilir; test, işlemi yapanın yönetici olduğunu ve başarısız denemenin başarılı ödemeden önce geldiğini denetler.

**Değiştirilerek kabul edilen**

- Kısıtlı müşteri kuralı `i % 40 === 39` → `=== 7`: test hacminde (30 müşteri) de bir kısıtlı hesap olsun. Rastgele sayı sırası değişmez; kısıtlı hesap sayısı 4 → 5.

**Reddedilen**

- Ödeme "beklemede" durumu için örnek kayıt üretmek. Gerekçe: uygulama bu durumu hiç kullanmıyor; üretmek gerçekte oluşmayan veri olurdu.
- Yeni metodu yerleştirmek için ilk kullanılan metin eşleşmesi yanlış yere denk gelip dosyanın bir bölümünü sildi; fark edilince dosya `git checkout` ile geri alındı ve değişiklik tek eşleşme denetimli betikle yeniden uygulandı (diff +125/−2 olarak kontrol edildi).

### 15.12.2026 · Kaan Şahin · Claude Code (ana oturum Claude Opus 5.5) · Veritabanı teslim maddesi denetimi ve çalıştırma sırası

| Alan | İçerik |
| --- | --- |
| Amaç | Teslim maddesinin ("SQL şeması, migration dosyaları, örnek veri dosyası/betiği ve çalıştırma sırası; ER diyagramı şemayla uyumlu") karşılandığını doğrulamak. |
| İstem özeti | "Bu var mı?" |
| Çıktı | `docs/veritabani.md` 1.2'ye örnek veri içe aktarma komutu ve yeni "1.3 Çalıştırma sırası" tablosu (migration → oluşturduğu tablolar → örnek veri). |
| Alt ajan kullanımı | Yok (denetim ana oturumda). |
| Doğrulama | `schema.sql` ile `migrations/001-004` normalize edilerek karşılaştırıldı: fark yalnızca `schema_migrations`. `MySqlSchemaErTest` WAMP MySQL'de 19/19 geçti (ER tasarim.md'den okunur). tasarim.md ve CLAUDE.md'deki ER blokları birebir aynı. Tablodaki migration–tablo eşlemesi dosyalardaki `CREATE TABLE` satırlarından doğrulandı. |

**Kabul edilen**

- Çalıştırma sırasının belgede tablo olarak yazılması. Gerekçe: README'de sıra vardı ama veritabani.md'nin "Yol B"si örnek veriyi ikinci adım olarak göstermiyordu; teslim maddesi sırayı açıkça istiyor.

### 15.12.2026 · Kaan Şahin · Claude Code (ana oturum Claude Opus 5.5) · Büyük hacimli sentetik örnek veri (yalnızca MySQL)

| Alan | İçerik |
| --- | --- |
| Amaç | Sunum ve rapor/arama/sayfalama denemeleri için çok daha fazla gerçekçi örnek veri; JSON deposu olduğu gibi kalacak. |
| İstem özeti | "Çok daha fazla sentetik veri üret … JSON için yapma, o olduğu gibi kalsın"; ardından commit, push ve PR. |
| Çıktı | `src/Seed/SyntheticDataSeeder.php` (sabit tohum `Mt19937(20261215)`; 20 şehir, bölgeye göre olanak ve fiyat, sezon/hafta sonu/uzun konaklama kuralları, birim başına geçmişten geleceğe zaman çizelgesi, her durumdan rezervasyon, ödeme/iade, yorum, favori, bildirim, şikâyet, takvim istisnası; fotoğraf yok), `DemoSeeder::run(synthetic)` + `volumeNote`, `Settings::demoExtraVolume()` (JSON'da `[0, 0, 0]`), `config/app.php` `demo_ek_ilan=60`, `demo_ek_musteri=180`, `demo_ek_ilan_sahibi=20`; web otomatik yüklemesi yalnızca el yapımı veri; `tests/Integration/SyntheticDataSeederTest.php`; yeniden üretilen `database/ornek-veri.sql` (~11 MB); README, veritabani.md, CLAUDE.md. |
| Alt ajan kullanımı | Bu iş ana oturumda yapıldı (seeder iş kurallarına sıkı bağlı olduğu için bölünmedi). |
| Doğrulama | WAMP MySQL 8.4.7: `composer migrate:fresh` 72 sn; 215 kullanıcı, 68 ilan, 230 birim, 10.098 rezervasyon, 3.900 yorum, 9.513 ödeme; tutarlılık denetimi 0 ihlal. `ornek-veri.sql` ayrı veritabanına `schema.sql` ile birlikte içe aktarılıp sayımlar karşılaştırıldı. Seeder testleri MySQL'de 7 test / 10.246 doğrulama (toplam = kalemler, iade = ödeme kaydı, gelecekte kayıt yok, her durumdan örnek, @evotel.test, fotoğraf yok, aynı tohum aynı veri). `composer test`, `composer test:mysql`, PHPStan, PHPCS sonuçları PR açıklamasında. |

**Kabul edilen**

- Sentetik verinin doğrudan tablolara değil, uygulamanın kendi servisleriyle (fiyat teklifi, iade hesabı, `updateStatusIf`, `releaseNights`) üretilmesi. Gerekçe: veri iş kurallarıyla çelişemez; tutarlılık denetimi bunu doğrular.
- Sabit tohum. Gerekçe: aynı gün aynı veri; testte tekrarlanabilirlik.
- Web isteğiyle tetiklenen otomatik yüklemenin yalnızca el yapımı veriyi yüklemesi. Gerekçe: büyük yükleme bir istek süresine sığmaz.

**Değiştirilerek kabul edilen**

- PHPStan, ardışık `getInt(1, 100)` çağrılarını aynı değer sanıp olasılık eşiklerini "ölü dal" saydı. Çağrılar `@phpstan-impure` işaretli `roll()` yardımcısına taşındı; üretilen veri değişmedi.

**Reddedilen**

- JSON deposunda 1/6 hacimle sentetik veri ve `JsonDatabase` benzersizlik dizini. Gerekçe: kullanıcı JSON deposunun olduğu gibi kalmasını istedi; JSON çekirdek kodu değişmemeli.

### 15.12.2026 · Kaan Şahin · Claude Code (ana oturum Claude Opus 5.5; alt ajanlar Claude Sonnet) · MySQL testleri, MySQL izlenebilirlik dosyası ve WAMP denemesi

| Alan | İçerik |
| --- | --- |
| Amaç | Ders veritabanı şartlarının (MySQL bağlantısı, 3NF/ER, SQL dosyası, örnek veri, JOIN, indeks, koşullu UPDATE, transaction + satır kilidi) her birinin MySQL'de otomatik testle kanıtlanması; bunun izlenebilirlik dosyasıyla gösterilmesi; WAMP'ın kendi MySQL'inde (root, boş şifre, 3306) denenmesi. |
| İstem özeti | Ders şartları VT-01…VT-08 olarak kodlandı ve alt ajanlara verildi; testlerin JSON kipinde atlanıp MySQL'de koşması, şemaya ve `src/`'ye dokunulmaması, ER diyagramının bağlayıcı olması istendi. |
| Çıktı | `tests/Integration/MySql/MySqlSchemaErTest.php` (19 test: ER diyagramı tasarim.md'den okunup information_schema ile tablo/sütun/tip/NULL/PK/FK/UK/ENUM karşılaştırması; InnoDB/utf8mb4; FK/UNIQUE/CHECK reddi; `schema.sql` + `ornek-veri.sql` ayrı veritabanına içe aktarma), `MySqlQueryIndexTest.php` (10 test: depo sorgularının EXPLAIN'de beklenen indeksi kullanması, her migration indeksinin veritabani.md'de gerekçesiyle geçmesi, JOIN'li rapor sorgusunun elle hesaplanan doluluk/net gelirle ve `reportRows`/`ReportService` ile aynı sonucu vermesi), `MySqlConcurrencyTest.php` (9 test: iki bağlantıyla koşullu UPDATE yarışı, onay–iptal yarışı, UNIQUE ihlalinde ROLLBACK, aynı/farklı birim kilidi, kilit altında lazy expiry, READ COMMITTED + 5 sn), `tests/Support/RecordingMySqlDatabase.php`, `MySqlStorageTest` testlerine VT kodları, `bin/izlenebilirlik-mysql.php` + `composer test:mysql:izlenebilirlik`, `docs/izlenebilirlik-mysql.md`; README, CLAUDE.md, veritabani.md güncellemeleri. |
| Alt ajan kullanımı | 4 Sonnet ajanı paralel çalıştı (ER/şema, sorgu/indeks, eşzamanlılık: `veritabani-uzmani`; izlenebilirlik üreticisi: `gelistirici`). Çakışmasınlar diye her ajan 3310'daki geçici sunucuda ayrı bir `_test` veritabanı kullandı. Kod incelemesi, tam koşular ve WAMP denemesi ana oturumda. |
| Doğrulama | Geçici MySQL (3310): 294 test, 2451 doğrulama, 0 hata. **WAMP MySQL 8.4.7 (3306, root, boş şifre)**: `composer migrate:fresh` şemayı ve örnek veriyi kurdu; `composer test:mysql:izlenebilirlik` 294 test / 2451 doğrulama, 0 hata; uygulama ortam değişkeni olmadan WAMP'a bağlanıp `/`, `/ara`, `/ilan/1`, `/giris` sayfalarını 200 ile, `/api/musaitlik` ucunu JSON ile yanıtladı. JSON: 294 test, 45 atlanan (yalnızca MySQL'de koşanlar). PHPStan seviye 6 ve PHPCS hatasız. İzlenebilirlik: 8/8 VT kodunun testi var, 242 test metodunun hepsi MySQL'de geçti. |

**Kabul edilen**

- ER uyum testinin diyagramı `docs/tasarim.md`'den okuması. Gerekçe: diyagram bağlayıcı; ER ile şema ayrışırsa test kırılır, elle tutulan ikinci bir liste gerekmez.
- EXPLAIN testlerinin 300 rezervasyonluk veri kurup `ANALYZE TABLE` çalıştırması. Gerekçe: birkaç satırlık tabloda optimizer tam taramayı seçebilir; sonuç kararlı olmalı.
- Yarış testlerinin iki ayrı PDO bağlantısı ve sıralı COMMIT ile kurulması. Gerekçe: tek PHP sürecinde gerçek paralellik yok; 50 süreçli yarış zaten `ParallelReservationTest`'te; bu testler belirli bir sırayı kesin olarak sınar.

**Değiştirilerek kabul edilen**

- ER testi ilk hâlinde `capacity`/`guest_count` (TINYINT) ve TEXT sütunları ER'deki `int`/`string` ile uyumsuz saydı. Ajan, ER'deki genel tiplerin fiziksel tipleri kapsadığını kabul edecek şekilde eşlemeyi genişletti; CLAUDE.md'deki "fiziksel tip serbest" kuralıyla uyumlu olduğu için kabul edildi.
- İzlenebilirlik dosyası "Toplam test 242" yazıyordu, PHPUnit 294 sayıyordu (veri sağlayıcılı durumlar). Ana oturum etiketi "Test metodu (… veri sağlayıcılı durumlar tek metotta birleşir)" yaptı.
- `docs/veritabani.md` 5.3'teki EXPLAIN örneği ENUM'da olmayan `status = 'yayinda'` değerini kullanıyordu (sorgu-indeks ajanı fark etti). WAMP'ta `aktif` ile yeniden çalıştırılıp çıktı güncellendi.
- `composer.json`'da ajanın bozduğu `"analiz":` biçimi düzeltildi.

**Reddedilen**

- FK için MySQL'in kendiliğinden açtığı 6 indeksin (`fk_audit_actor` vb.) migration'a ayrı `KEY` olarak yazılması önerisi uygulanmadı. Gerekçe: şema değişikliği; davranış doğru, test bu indeksleri adlarıyla tanıyor.
- Servisi yönetici izniyle başlatma (`sc start wampmysqld64`) erişim engeline takıldı; yönetici yetkisi alınmaya çalışılmadı, WAMP'ı kullanıcı kendisi başlattı.

### 15.12.2026 · Kaan Şahin · Claude Code (ana oturum Claude Opus 5.5; alt ajanlar Claude Sonnet) · MySQL varsayılan depo (final, #77)

| Alan | İçerik |
| --- | --- |
| Amaç | Uygulamayı MySQL'e bağlamak (ders yürütücüsünün ayarı: kullanıcı `root`, şifre boş) ve ders şartlarındaki "tabloları oluşturan SQL dosyası", "örnek veri dosyası", "indeks kullanımı ve gerekçesi" maddelerini tamamlamak. |
| İstem özeti | Kullanıcı varsayılanı MySQL yapmayı onayladı. CLAUDE.md'deki Veritabanı, Eşzamanlılık ve ER diyagramı kuralları alt ajanlara bağlam olarak verildi. Bütün denemeler 3310 portundaki geçici MySQL'de yapıldı (3306'ya dokunulmadı). |
| Çıktı | `config/app.php` (`'storage'` varsayılanı `mysql`); `bin/seed.php` (tablo yoksa "önce composer migrate" mesajı, bağlantı hatası yakalanıyor); `bin/gorev.php` (bağlantı hatası anlaşılır mesajla); `database/schema.sql` (001–004'ün birleşik kopyası + `schema_migrations` kaydı); `database/ornek-veri.sql` (örnek veri, `mysqldump`); `docs/veritabani.md` (bağlantı, 3NF, JOIN'li sorgu, her indeksin gerekçesi, gerçek EXPLAIN çıktıları, eşzamanlılık); `tests/Integration/StorageDownWebTest.php` (MySQL kapalıyken 503 sayfası); `tests/Unit/Support/SettingsTest.php`; `README.md` ve `docs/tasarim.md` Bölüm 13 kurulum anlatımı; `CLAUDE.md` Bölüm 1. |
| Alt ajan kullanımı | 4 Sonnet ajanı paralel çalıştı, dosya kümeleri ayrıldı: `veritabani-uzmani` (schema.sql + ornek-veri.sql), `veritabani-uzmani` (veritabani.md + EXPLAIN), `gelistirici` (varsayılan depo, betikler, testler), `belge-yazici` (README, tasarim.md). Ardından `test-dogrulayici` (Sonnet) tüm kalite kapılarını çalıştırdı. Kod incelemesini ana oturum yaptı. |
| Doğrulama | PHPUnit JSON: 256 test, 1915 doğrulama, 7 atlanan (MySQL'e özgü), 0 hata. PHPUnit MySQL (`EVOTEL_TEST_STORAGE=mysql`): 256 test, 1969 doğrulama, 0 hata (50 paralel rezervasyon testi dahil). PHPStan seviye 6 ve PHPCS PSR-12 hatasız. `schema.sql` + `ornek-veri.sql` boş veritabanına hatasız yüklendi, satır sayıları seeder çıktısıyla aynı; ardından `php bin/migrate.php` "uygulanacak migration yok" dedi; `/`, `/ara`, `/ilan/1`, `/giris` 200 döndü. EXPLAIN'lerde `type=ALL` yok. |

**Kabul edilen**

- Varsayılan depoyu `config/app.php`'de `mysql` yapma; JSON'un `EVOTEL_STORAGE=json` ile seçilebilir kalması. Gerekçe: ders final şartı MySQL; depo seçimi tek yerde (`Container::repository()`) olduğu için servis/controller/görünüm değişmedi.
- Testlerin kendi varsayılanının JSON kalması (`EVOTEL_TEST_STORAGE`). Gerekçe: testler MySQL olmadan da çalışabilmeli; MySQL'de aynı paket `composer test:mysql` ile koşuyor.
- `Kernel` zaten `StorageUnavailableException` için 503 veriyordu; kod yerine yalnızca test eklenmesi. Gerekçe: davranış doğruydu, eksik olan güvenceydi.
- `docs/veritabani.md`'deki indeks tablosu ve EXPLAIN çıktıları. Gerekçe: gerçek sorgular repository kodundan alınmış, gerçek sunucuda çalıştırılmış; kullanılmayan iki indeks (`ix_complaints_status`, `ix_audit_entity`) dürüstçe "sorgu yok" diye yazılmış.

**Değiştirilerek kabul edilen**

- `SettingsTest`: ajanın yazdığı test, ortamda `EVOTEL_DB_PORT` tanımlıyken kırılıyordu (3306 beklerken 3310 geldi; test doğrulayıcı ajan buldu). Ana oturum testi bağlantı ortam değişkenlerini geçici olarak kaldırıp geri koyacak biçimde düzeltti ve root/boş şifre/3306/evotel değerlerinin hepsini denetler hâle getirdi.
- `database/schema.sql`: ajanın dosyası phpMyAdmin'den içe aktarıldıktan sonra `composer migrate` çalıştırılırsa aynı tabloları yeniden kurmaya çalışıp hata verecekti (`schema_migrations` boş kalıyordu). Ana oturum incelemede fark etti; dosyanın sonuna 001–004'ü uygulanmış işaretleyen `schema_migrations` kaydı eklendi ve içe aktarma + migrate denemesiyle doğrulandı.
- `docs/veritabani.md`: ajanlar paralel çalıştığı için belgede "`ornek-veri.sql` depoda yok" notu kalmıştı; dosya diğer ajanca üretildiği için not düzeltildi.

**Reddedilen**

- Kullanılmayan indeksleri silme ve ilan arama süzgeçlerini SQL'e indirme önerileri (veritabani.md "Öneriler") bu çalışmada uygulanmadı. Gerekçe: şema değişikliği yeni migration ve kullanıcı onayı ister; mevcut davranış testlerle doğru.
- Migration 003'teki yanlış "BR-22" yorumunu (doğrusu BR-21) dosyada düzeltme önerisi reddedildi. Gerekçe: uygulanmış migration düzenlenmez (CLAUDE.md); düzeltme belgede yapıldı.

### 15.12.2026 · Kaan Şahin · Claude Code (ana oturum Claude Opus 5.5; alt ajanlar Claude Sonnet ve Claude Haiku) · CLAUDE.md ve alt ajan tanımları

| Alan | İçerik |
| --- | --- |
| Amaç | Yapay zekânın bu depoda uyacağı kuralları tek dosyada (`CLAUDE.md`) toplamak; işi bölmek için alt ajan tanımlarını hazırlamak; MySQL bağlantısına (kullanıcı `root`, şifre boş) hazırlık. |
| İstem özeti | Ders belgesinin "Veritabanı" (MySQL, 3NF, tabloları oluşturan SQL ve örnek veri dosyası, en az bir JOIN'li sorgu, indeks kullanımı ve gerekçesi) ve "Eşzamanlılık" (koşullu UPDATE + etkilenen satır kontrolü, transaction ve satır kilidi) maddelerinin CLAUDE.md'nin başında olması; `docs/tasarim.md` Bölüm 3'teki ER diyagramına kesinlikle bağlı kalınması; depodaki tüm belgelerin okunup kurallarının CLAUDE.md'ye alınması istendi. Rutin işler Sonnet, en basit işler Haiku alt ajanlarına; kod incelemesi ana oturumda. |
| Çıktı | `CLAUDE.md` (11 bölüm: 1 Veritabanı, 2 Eşzamanlılık, 3 ER diyagramı birebir, 4 Mimari, 5 Çekirdek iş kuralları, 6 Güvenlik ve arayüz, 7 Test, 8 Belgeler, 9 Güvenli çalışma, 10 Komutlar, 11 Alt ajanlar); `.claude/agents/` altında `gelistirici`, `veritabani-uzmani`, `test-dogrulayici`, `belge-yazici` (Sonnet) ve `basit-isci` (Haiku). |
| Alt ajan kullanımı | 8 Sonnet ajanı belgeleri paralel okudu (SRS üç parça, tasarim.md iki parça, teslim/süreç/yedekleme, test/hata belgeleri, README + yapay zekâ günlüğü) ve ~430 kural çıkardı. 1 Sonnet ajanı MySQL şemasını ER diyagramıyla karşılaştırdı. 1 Haiku ajanı yalnızca tablo envanterini listeledi. Ana oturum kuralları süzüp CLAUDE.md'yi yazdı. |
| Doğrulama | ER bölümü `docs/tasarim.md` satır 232–452 ile `diff` karşılaştırmasında birebir aynı. ER denetimi: 20 tablonun 20'si migration'larda (001–004) ve `JsonSchema.php`'de var; sütun adları, PK/UK/FK ve ENUM değerleri ER ile uyumlu, fazladan veya eksik tablo yok. Kod değişmediği için testler yeniden çalıştırılmadı. |

**Kabul edilen**

- Alt ajanların belgelerden çıkardığı kurallar (katman kuralları, yarı açık aralık, bekletme süreleri, fiyat/iade sayıları, güvenlik kuralları): her biri kaynağıyla (dosya:satır) geldi; ana oturum SRS ve tasarim.md ile karşılaştırıp aldı.
- ER denetiminin "şema ER ile uyumlu" sonucu: haiku envanteri ve migration dosyalarındaki 20 `CREATE TABLE` ile çapraz doğrulandı.

**Değiştirilerek kabul edilen**

- Bir alt ajan oturum zaman aşımını "30 dakika" olarak raporladı; `config/app.php` ve README 60 dakika diyor. CLAUDE.md'ye 60 dakika yazıldı (gerekçe: tek doğru kaynak `config/app.php`, `SettingsTest` bunu SRS ile denetliyor).
- ER denetimi şemada ER'de yazmayan NULL olabilirlik, CHECK kısıtı ve ek indeksler buldu (ör. `reservations.expires_at`, `ix_reservations_overlap`). Bunlar ER ile çelişmediği için şema değiştirilmedi; CLAUDE.md'ye "fiziksel tip, ek indeks ve CHECK diyagramla çelişmediği sürece serbest" kuralı eklendi.
- İlk CLAUDE.md taslağında `database/schema.sql` ve `database/ornek-veri.sql` var gibi yazılmıştı; dosyalar henüz yok. "bulunmalıdır; yoksa veritabani-uzmani üretir" diye düzeltildi.

**Reddedilen**

- ER denetiminin "`reviews.customer_id` kaldırılsın veya 3NF istisna listesi genişletilsin" önerisi uygulanmadı. Gerekçe: ER diyagramı bağlayıcıdır ve sütun ER'de var; değişiklik ancak ekip/kullanıcı onayıyla ER ile birlikte yapılabilir.
- Varsayılan veri deposunu şimdi MySQL'e çevirmek bu oturumda yapılmadı. Gerekçe: belgelerde (README, teslim dokümanı) Aşama 2 kuralı olarak reddedilmiş, final işine (GitHub #77) bırakılmış; kullanıcının açık onayı bekleniyor.

### 07.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5)

| Alan | İçerik |
| --- | --- |
| Amaç | Aşama 2 (veritabanısız geliştirme) prototipinin yazılması ve Aşama 1 belgelerindeki eksiklerin giderilmesi |
| İstem özeti | Ders proje belgesindeki ortak şartlar (zorunlu ve bonus), proje 12 kartı (zorunlu özellikler), depodaki SRS v2.3, tasarim.md ve 6 arayüz taslağı bağlam olarak verildi. Yalnızca Aşama 2'ye uyan zorunlu ve bonus maddelerin yapılması, SRS ve ders kurallarından sapılmaması istendi. Mimari tablo (Controller → Service → Repository) ve SRS Bölüm 4.7 sınıf eşlemesi her adımda kural olarak uygulandı (risk R7). |
| Çıktı | `src/` (katmanlı mimari, JSON depo, çekirdek servisler, Strategy ve State desenleri), `views/` (Bootstrap arayüz), `config/`, `bin/`, `tests/` (137 PHPUnit testi), `docs/srs.md` (SRS'in .docx'ten Markdown'a dönüşümü), `docs/tasarim.md` düzeltmeleri, `README.md` |
| Doğrulama | Tüm testler çalıştırıldı (137 test, 429 doğrulama; 50 paralel süreçle çift rezervasyon testi dahil). PHPStan seviye 6 ve PSR-12 denetimi hatasız. Uygulama tarayıcıda uçtan uca denendi: arama, ilan detayı, takvim, giriş, rezervasyon, simüle ödeme, iptal ve iade, ilan sahibi onayı, resim yükleme, rapor ve CSV. SRS örnek hesapları (AC-23: 4.420,00 TL; AC-24: 9.523,80 TL; iade örnekleri) testlerle birebir doğrulandı. |
| Dikkat edilecekler (07.11) | Her üyenin sunumda açıklayabilmesi için kodun okunması gerekir. Önerilen okuma sırası: `config/routes.php` → `src/Core/Kernel.php` → `src/Controller/ReservationController.php` → `src/Service/ReservationService.php` → `src/Service/BookingConflictService.php` → `src/Service/PricingService.php` ve `Pricing/` → `src/Service/RefundService.php` → `src/Service/State/` → `src/Repository/Json/JsonDatabase.php`. SRS'nin açık bıraktığı noktalarda verilen kararlar tasarim.md bölüm 12.2'dedir; ekip ve ders yürütücüsüyle teyit edilmelidir. |

### 08.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5)

| Alan | İçerik |
| --- | --- |
| Amaç | Projenin ders standart tablosuna (dil, mimari, tasarım, veri erişimi, veritabanı, eşzamanlılık, güvenlik, etkileşim, test, kod kalitesi, süreç) göre yeniden taranması; eksik ve yanlışların düzeltilmesi; SRS'teki her gereksinimin GitHub'da aşamalandırılması. |
| İstem özeti | Standart tablosunun görüntüsü, önceki zorunlu şartlar ve SRS v2.3 verildi. Verilerin JSON'da kalması, mimarinin SRS'e göre düzeltilmesi, framework kullanılmaması ve ekip deposuna hiçbir şey gönderilmemesi istendi. |
| Çıktı | JSON AJAX ucu (`ApiController`, `/api/musaitlik`); SRS 4.7 düzeltmeleri (arama `AvailabilityService`'i kullanıyor, `ReservationController` yalnızca `ReservationService`'e bağlı, `reserveNights()`, oda bazında fotoğraf FR-46); PDO + MySQL katmanı (`src/Repository/MySql`, 17 depo, `Migrator`), `database/migrations` (3NF, FK/UNIQUE/CHECK), JOIN'li rapor sorgusu (`reportRows`), birim satır kilidi (`SELECT … FOR UPDATE`) ve kilit zaman aşımında yeniden deneme; NFR-09 yedekleme (`BackupService`, `bin/yedek.php`, günlük yedek); gereksinim–test izlenebilirlik üreticisi (`bin/izlenebilirlik.php`, `docs/test-izlenebilirlik.md`); 56 yeni test (toplam 193); `.gitattributes` (LF); GitHub'da 3 aşama milestone'u, 27 etiket ve 76 issue (her FR/NFR bir issue). |
| Doğrulama | 193 testin tamamı hem JSON hem MySQL 8.4 deposunda geçti (MySQL'de 50 paralel süreçli testler dahil; SRS 4.8 gereği uygulama kontrolü kapalıyken de yalnızca UNIQUE kısıtıyla tek kayıt). NFR-16 kapsamı dört çekirdek serviste %96–%99,7. PHPStan seviye 6 (testler dahil) ve PSR-12 hatasız. MySQL modunda sayfalar ve JSON API gerçek sunucuyla denendi; geri yükleme denemesi JSON, MySQL ve JSON → MySQL için yapıldı ([yedekleme.md](yedekleme.md)). 50 eşzamanlı aramada p95: JSON 597 ms, MySQL 631 ms. |
| Dikkat edilecekler (08.11) | Varsayılan depo bilinçli olarak JSON bırakıldı (Aşama 2 kuralı); finalde MySQL'e geçiş GitHub #77'de. Tarayıcı uyumluluğu (NFR-07/AC-10) ile klavye ve kontrast denetimi (NFR-12) elle yapılmalı (#57, #51). GitHub Projects panosu için hesap sahibinin `gh auth refresh -s project` çalıştırması gerekiyor (#71). Sunumda açıklanması önerilen yeni dosyalar: `src/Repository/MySql/MySqlDatabase.php`, `MySqlReservationRepository.php` (`lockUnit`, `reportRows`), `database/migrations/003_rezervasyonlar.sql`, `src/Core/Container.php` (`repository()`), `src/Service/BackupService.php`. |

### 08.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Projects panosu

| Alan | İçerik |
| --- | --- |
| Amaç | GitHub Projects backlog panosunun kurulması (#71) ve issue önceliklerinin SRS ile denetlenmesi |
| İstem özeti | Hesap sahibi `gh auth refresh -s project` ile pano yetkisini verdi ve kurulumu onayladı. Ders standart tablosundaki "GitHub Projects backlog" şartı ve #71'in kabul ölçütü (Yapılacak / Yapılıyor / Bitti sütunları, milestone'a göre gruplama) kural olarak verildi. |
| Çıktı | [GitHub Projects panosu](https://github.com/users/Kayazilim/projects/1) (private, depoya bağlı): 76 issue ve 2 PR; Türkçe Status sütunları (seçenek kimlikleri korunarak yeniden adlandırıldı, böylece hazır otomasyonlar çalışmaya devam ediyor); SRS önceliğinden doldurulan Öncelik alanı; Pano (Kanban), Backlog ve aşama başına üç filtreli görünüm. 18 çekirdek FR issue'suna eksik `zorunlu` etiketi eklendi. README'deki süreç satırı panoya bağlandı. |
| Doğrulama | SRS'teki 65 gereksinimin önceliği issue etiketleri ve pano alanıyla tek tek karşılaştırıldı; düzeltmeden sonra uyuşmazlık 0. Aşama görünümlerindeki kart sayıları (2 / 68 / 6) milestone'larla aynı. #71 kapatılınca kartı kendiliğinden Bitti sütununa geçti (otomasyon canlı denendi). Açık kalan issue'lar: #51, #57, #77. |
| Dikkat edilecekler (08.11) | Düzeltilen hata: önceki issue planı SRS'teki "Zorunlu · ÇEKİRDEK" biçimini tanımadığı için 18 FR'de (#9, #13–#16, #18–#22, #24–#26, #28, #30, #33, #34, #48) `zorunlu` etiketi eksik kalmıştı. Pano ve depo private; ekip üyelerinin ve ders yürütücüsünün görmesi için ikisine de erişim verilmeli. Bir kart elle Bitti sütununa çekilirse issue'su da kapanır ("Auto-close issue" otomasyonu). Tek tabloda milestone'a göre gruplama arayüzden açılır (Backlog → ▾ → Group by → Milestone); GitHub API bu ayarı desteklemiyor. |

### 08.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Parola sıfırlama e-postası

| Alan | İçerik |
| --- | --- |
| Amaç | Yerel sunucuda bildirilen sorunun giderilmesi: kayıtlı olmayan e-postada da "gönderildi" deniyor, sıfırlama bağlantısı gelmiyor, gelse de e-posta kutusunda görünmüyor (FR-04). |
| İstem özeti | Kullanıcının hata bildirimi; ardından "devam et, yapamadığını yap". Ders kuralları (framework ve harici kütüphane yok, katmanlı mimari) ve SRS FR-04 bağlam olarak verildi. |
| Çıktı | Kök neden: akış kayıtlı adreste çalışıyordu (ileti `storage/mail`'e yazılıyor, bağlantı açılıyordu); kayıtlı olmayan adreste aynı yanıt bilinçliydi (hesap varlığı sızdırılmaz); simüle e-posta tarayıcıdan görülemiyordu; dosya yazılamazsa hata yutuluyordu. Yapılanlar: `/posta-kutusu` geliştirme sayfası (`FileMailbox`, `MailboxController`; yalnızca yerel istek, `EVOTEL_POSTA_KUTUSU` ile kapanır, `Cache-Control: no-store`); isteğe bağlı gerçek gönderim (`SmtpMailer`: STARTTLS/TLS, AUTH PLAIN/LOGIN, UTF-8 konu, kütüphanesiz; ayarlar git'e girmeyen `config/yerel.php`'de, deneme aracı `bin/eposta-dene.php`); yazma hatasında `MailDeliveryException` → 503 + günlük; sayfa ve bildirim metinleri netleştirildi. 16 yeni test (`FileMailerTest`, `FileMailboxTest`, `SmtpMailerTest` + sahte SMTP sunucusu, `PasswordResetWebTest`, `SettingsTest`). |
| Doğrulama | 209 testin tamamı JSON ve MySQL 8.4'te geçti; PHPStan ve PHPCS hatasız (eski bir satır uzunluğu uyarısı da giderildi). SMTP istemcisi testte açılan sahte bir sunucuyla, TLS yolu gerçek sunucuyla denendi (smtp.gmail.com:587; kimlik bilgisi olmadan, ileti göndermeden): STARTTLS ve Windows'ta sertifika doğrulaması çalıştı. Yerel sunucuda deneme hesabıyla uçtan uca denendi: kayıt → sıfırlama talebi → posta kutusu → bağlantı → yeni parola → yeni parolayla giriş; bağlantının ikinci kullanımı reddedildi. |
| Dikkat edilecekler (08.11) | Posta kutusu sayfası tüm sıfırlama bağlantılarını gösterir; yalnızca geliştirmede ve bu bilgisayardan açılır, bir sunucuya kurulursa kapatılmalı. Gmail için normal parola değil uygulama şifresi gerekir ve yalnızca `config/yerel.php`'de tutulur. Gerçek Gmail gönderimi hesap sahibinin uygulama şifresiyle ayrıca denenmeli. SMTP kipinde gönderim eşzamanlı olduğu için yanıt süresi hesap varlığını sezdirebilir (tasarim.md 12.2'de not edildi). |

### 08.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) + Lovable · Arayüz, örnek veri ve şikâyet akışı

| Alan | İçerik |
| --- | --- |
| Amaç | Yerel arayüzün resmi ve minimalist biçimde iyileştirilmesi, örnek veride daha çok yorum ve otel/ev fotoğrafı, şikâyetin nereye düştüğünün netleştirilmesi (veriler JSON'da kalır). |
| İstem özeti | Kullanıcı: "arayüzü güzel yap, resmi minimalist; şikâyet edince nereye düşecek unutma; yorum sayısı daha fazla olsun; otellerin ve evlerin resimleri olsun; Lovable bağladım". Ders kuralları (framework yasak; HTML/CSS/Bootstrap; resim/ikon dosyası yok) bağlam olarak verildi. |
| Çıktı | Lovable'da yalnızca ön yüzlü bir tasarım prototipi hazırlandı ("EvOtel Konaklama Rehberi", 7 sayfa, 4 kredi); renk, yazı ve boşluk değerleri ve sayfa düzenleri PHP görünümlerine Bootstrap 5 ile aktarıldı (`public/assets/app.css`, `views/`), prototipin React kodu kullanılmadı. Şikâyet akışı: yöneticilere bildirim, Şikâyetlerim sayfası, yönetici yanıtında şikâyet sahibine bildirim, formda ilan seçimi. Örnek veri: 6 yeni müşteri, 36 geçmiş konaklama ve ilana özgü metinlerle 43 yorum; `DemoPhotoPainter` ile GD üzerinden çizilen 36 ilan/oda fotoğrafı (depoda resim dosyası yok). İlan sayfasında galeri, oda fotoğrafları ve puan dağılımı. 9 yeni test. |
| Doğrulama | 218 testin tamamı JSON ve MySQL 8.4'te geçti; PHPStan ve PHPCS hatasız; T-11 tutarlılık denetimi boş. Sayfalar ekran görüntüsüyle kontrol edildi (ana sayfa, ilan detayı, arama); 375 px genişlikte yatay taşma ölçüldü ve ilan sayfasındaki taşma (sütun boşluğu) giderildi. Yerel veri yeniden yüklenmeden önce yedek alındı (`storage/backups/`). |
| Dikkat edilecekler (08.11) | Lovable prototipi yalnızca tasarım kaynağıdır; projeye kod olarak girmez (framework yasağı). Fotoğraflar sade çizimlerdir, gerçek fotoğraf değildir; gerçek fotoğraflar ilan sahibi panelinden yüklenebilir. `composer seed` verileri sıfırlar: yeni hesaplar ve kayıtlar silinir, örnek veri yeniden çizilir (yaklaşık 3–4 sn). |

### 09.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Kural denetimi

| Alan | İçerik |
| --- | --- |
| Amaç | Projenin ders belgesindeki zorunlu kurallara göre baştan denetlenmesi. |
| İstem özeti | Kullanıcının o ana kadar verdiği bütün talimatlar ve ders belgesi konuşma kaydından yeniden okunup proje madde madde karşılaştırıldı. |
| Çıktı | Bulunan ihlal: ortak şartlardaki "Resim, ikon veya çizim dosyası hazırlanmaz" kuralına karşın örnek veri GD ile 36 çizim üretiyordu. `demo_photos` kapatıldı, örnek veri emoji yer tutucuya döndü; README ve tasarim.md düzeltildi. Raporlanan diğer konular: kod yalnızca hesap sahibinin private deposunda (ekip deposunda ve diğer üyelerin commit'lerinde Aşama 2 kodu yok), kapsamın vizeden geniş olması, CDN bağımlılığı, indeks gerekçesinin yazılı olmaması. |
| Doğrulama | Yerel veri yedeklenip yeniden yüklendi (fotoğraf 0); testler çalıştırıldı. |
| Dikkat edilecekler (09.11) | Kural dışı istekler (ör. örnek veride görsel) uygulanmadan önce kurala aykırılığı kullanıcıya sorulmalı. |

### 10.11.2026 · Kaan Şahin · Claude Code (Claude Fable 5) · Aşama 2 denetimi ve düzeltmeler

| Alan | İçerik |
| --- | --- |
| Amaç | Projenin Aşama 2 kurallarına (ortak şartlar, kısmi yenileme kalıbı, 12 numaralı kart) göre baştan sona denetlenmesi ve bulunan eksik ve hataların düzeltilmesi. |
| İstem özeti | "Eksik var mı, yanlış var mı bak; varsa düzelt; hocanın talimatlarına kesin uy; şu an yalnızca Aşama 2'deyiz." Bağlam: ders belgesindeki zorunlu ve bonus şartlar, 3. bölümdeki kısmi yenileme kalıbı ve dikkat notları, 12 numaralı proje kartı. |
| Çıktı | (1) Oturum zaman aşımı çalışmıyordu: 5 saniyede bir yenilenen bölümler oturumu canlı tutuyordu. `/parca/` istekleri artık kullanıcı işlemi sayılmıyor; oturumu olmayan arka plan isteği giriş sayfası yerine `401` alıyor ve bildirim sayacı betiği giriş sayfasına gidiyor (`src/Core/Kernel.php`, `views/layout.php`). (2) Parça isteğinde hata olunca bölümün içine tam hata sayfası basılıyordu; artık tek satırlık uyarı dönüyor (`views/errors/fragment.php`). (3) Yönetici şikâyet formu: 2000 karakterden uzun not "beklenmeyen hata" veriyor, listede olmayan durum sessizce "İnceleniyor" oluyordu; ikisi de anlaşılır mesajla reddediliyor (`AdminController`, `views/admin/complaints.php`). (4) UTF-8 olmayan girdi 500 yerine açıklamalı `400` alıyor (`Request::hasInvalidEncoding`). (5) Sayfa yenilenmeden gönderilen favori formu dönüş adresini koruyor (`ProfileController`). (6) İlan formundaki seçim alanlarının hata mesajları gösteriliyor; fiyat kuralları tablosu telefonda kendi içinde kayıyor (`views/host/`). (7) 09.11'de yalnızca kapatılan çizim kodu depodan silindi: `DemoPhotoPainter`, `demo_photos` ayarı ve çizim testleri. 9 yeni test yazıldı, çizimle ilgili 3 test kaldırıldı; README ve tasarim.md güncellendi. |
| Doğrulama | 224 testin tamamı JSON deposunda (1653 doğrulama; MySQL'e özel 7 test atlanır) ve MySQL 8.4'te (1707 doğrulama) geçti; PHPStan ve PHPCS hatasız; izlenebilirlik tablosu yeniden üretildi. Ayrı veri klasörüyle çalışan geçici yerel sunucuda elle denendi: oturumsuz parça ve `fetch` istekleri `401`; bozuk kodlanmış girdi `400` (sayfa, parça ve JSON biçiminde); parça hataları kısa uyarı; şikâyet formunda uzun not ve geçersiz durum; 375 px genişlikte fiyat sayfasında yatay taşma yok; zaman aşımı 1 dakikaya indirilerek tarayıcıda sayaç isteklerinin oturumu uzatmadığı ve sürenin sonunda giriş sayfasına dönüldüğü görüldü. Örnek veride `<img>` yok, yükleme klasörü boş. |
| Dikkat edilecekler (10.11) | Davranış değişikliği: şikâyet güncellemede listede olmayan durum değeri artık reddediliyor. Doğrulama sayısı 1745'ten 1653'e düştü; nedeni çizim testlerinin kaldırılmasıdır, test sayısı arttı (218 → 224). `Kernel` içindeki 422 ve 409 dalları önlem amaçlıdır (denetleyiciler bu hataları kendileri karşılar), ayrı testleri yoktur. Bildirim sayacı dışındaki yenileme betikleri ders kalıbındaki gibi yanıtı doğrudan bölüme yazar; oturum bittiğinde yönlendirmeyi sayaç betiği yapar. Sunumdan önce `composer seed` çalıştırılmalı (bekletme süreleri tarihe bağlıdır). |

### 10.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Kural, plan ve kod çelişkisi denetimi

| Alan | İçerik |
| --- | --- |
| Amaç | Hocanın kurallarıyla kod arasında ve bizim planımızla (SRS, tasarim.md, README, GitHub panosu) kod arasında çelişki ya da eksik olup olmadığının denetlenmesi. |
| İstem özeti | "Eksik var mı kontrol et; hocanın yazdıklarında kodda kendisiyle çelişen, bizim yazdığımız plana göre kendisiyle çelişen var mı?" |
| Çıktı | Çelişki bulunan yer SRS NFR-12 (WCAG 2.1 AA) oldu: (1) ikincil metin rengi kırık beyaz zeminde 4,47:1, açık zeminde 4,21:1 idi; `#5f6672` yapıldı (tüm zeminlerde en az 4,5:1). Takvimde geçmiş gün numarası 2,16:1 idi, düzeltildi. (2) Klavye odağı %20 saydam gölgeyle neredeyse görünmüyordu; her öğeye 2 px koyu yeşil çerçeve eklendi. (3) Dört seçim listesi değer değişince formu kendiliğinden gönderiyordu (klavyede ok tuşu her basışta sayfayı yeniliyordu, WCAG 3.2.2); yanlarına "Göster" / "Uygula" düğmesi kondu. (4) Yönetici yorum listesinde puan yalnızca yıldızla gösteriliyordu; metin karşılığı eklendi. tasarim.md klasör yapısındaki eksik dosyalar tamamlandı ve erişilebilirlik kararı 12.2'ye yazıldı. 1 yeni test (`WebTest::testSelectsDoNotSubmitOnChange`). |
| Doğrulama | Kod tarafı: SRS iş kuralları BR-01–BR-30 (iade oranları, bekletme süreleri, sınırlar), katman kuralları (servislerde `$_POST`/HTML yok, controller'da SQL yok), tek çakışma kuralı, GET ile durum değiştiren rota olmaması, belgelerde adı geçen her dosya, rota, sınıf ve diyagram metodunun kodda bulunması tek tek denetlendi; çelişki çıkmadı. Projects panosu (82 bitti, 3 yapılacak) açık issue'larla tutarlı. Kontrast, geçici yerel sunucuda 26 sayfada (dört rol) tarayıcıda ölçüldü; klavyeyle oda seçimi denendi; 375 px genişlikte yatay taşma yok. 225 test JSON deposunda (1656 doğrulama; MySQL'e özel 7 test atlanır) ve MySQL 8.4'te (1710 doğrulama) geçti; PHPStan ve PHPCS hatasız; izlenebilirlik tablosu yeniden üretildi. |
| Dikkat edilecekler (10.11) | #51'in kontrast ve klavye maddeleri artık karşılanıyor, ama Lighthouse/axe ile resmî bir denetim yapılmadı; issue kapatılmadan önce elle bir kez daha bakılmalı. #57 (tarayıcı uyumluluğu, Safari ve iOS dahil) elle yapılacak. Kartın "önerilen desen" ve "önerilen yenilenen bölüm" satırları görülmediği için karta göre denetlenemedi. |

### 10.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Ekip deposuna aktarım paketleri

| Alan | İçerik |
| --- | --- |
| Amaç | Kaan Şahin'in kendi deposunda yapay zekâ ile geliştirilen Aşama 2 kodunun ekip deposuna, her üyenin kendi hesabıyla ve PR ile yüklenmesi için katmanlara bölünmesi. |
| İstem özeti | "Bu commitleri nasıl ayırıp herkes kendi başına düşeni asıl repoya yükleyecek?" Karar: MySQL katmanı Aşama 3'e bırakılsın. |
| Çıktı | Ekip deposu için yalnızca JSON kullanan sürüm hazırlandı: MySQL depo sınıfları, migration'lar, `bin/migrate.php` ve MySQL'e özel testler çıkarıldı; `Container`, `Settings`, testler ve belgeler buna göre sadeleştirildi (tasarim.md bölüm 13 "Aşama 3 planı" oldu). Kod, ayrı ayrı anlatılabilen 20 konuya (commit) bölündü: Utku 4 (proje iskeleti; yardımcı sınıflar; HTTP çekirdeği; Container ve test altyapısı), Onur 4 (modeller; istisnalar ve depo arayüzleri; JSON deposu; eşzamanlılık testleri), İrem 4 (fiyatlandırma; iptal ve iade; rezervasyon çekirdeği; diğer servisler), Kaan 8 (iki controller grubu; yerleşim ve tema; ziyaretçi, müşteri ve panel sayfaları; örnek veri ve araçlar; belgeler). Her commit kendi testleriyle birlikte; her üye kendi commit'leri için bir PR açar. |
| Doğrulama | JSON sürümünde 218 test / 1615 doğrulama geçti (atlanan yok), PHPStan ve PHPCS hatasız; izlenebilirlik tablosu bu sürümün sonuçlarıyla üretildi. 20 commit ekip deposunun son hâline sırayla uygulanarak denendi; sonuç kaynakla birebir aynı. |
| Dikkat edilecekler (10.11) | Kod yapay zekâ ile Kaan Şahin tarafından üretildi; her üye kendi paketini yüklemeden önce okuyup anlamalı ve bu günlüğe kendi inceleme notunu eklemelidir (ders kuralı: her üye projenin her bölümünü açıklayabilmeli). MySQL katmanı Kaan Şahin'in deposunda hazır; Aşama 3'te ayrı PR olarak eklenecek. |

### 12.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Aşama 2 ödev metnine uyum

| Alan | İçerik |
| --- | --- |
| Amaç | Projenin, dersin yayımladığı "Aşama 2 Ödevi: Veritabanısız Çalışan Prototip" metnine madde madde uydurulması. |
| İstem özeti | Ödev metni olduğu gibi verildi; eksiklerin bulunup giderilmesi istendi. |
| Çıktı | (1) Hatalı formda girilen değerler korunuyor: tek formlu sayfalar 422 ile, satır içi formlar PRG bozulmadan (`Controller::backWithInput`, `Session::flashForm`, `View::old`); 8 form düzeltildi. (2) Kısmi yenileme JSON ile: rezervasyon durumu `GET /api/rezervasyon/{no}/durum` üzerinden 5 saniyede bir güncelleniyor; süre kararı sunucuda. (3) Her `fetch` çağrısı hata yanıtında ve bağlantı kopunca anlaşılır uyarı gösteriyor (`bolumIstegi`, `jsonIstegi`, `bolumUyarisi`). (4) Çakışma ve fiyat birim testleri bellekte çalışan sahte depolarla yazıldı (`tests/Support/InMemory/`); sahte deponun gerçeğiyle aynı davrandığını gösteren sözleşme testi eklendi. (5) Kural bozma deneyi betiği (`bin/kural-boz.php`) ve sonucu (`docs/kural-bozma-deneyi.md`). (6) İzlenebilirlik dosyası ödevin istediği adla (`docs/izlenebilirlik.md`) ve kullanıcı hikâyesi bölümüyle üretiliyor. (7) Süreç raporu (`docs/surec-raporu.md`) ve bu günlükte "yapay zekânın yanıldığı durumlar" bölümü. 15 yeni test. |
| Doğrulama | JSON deposunda 240 test / 1755 doğrulama (MySQL'e özel 7 test atlanır), MySQL 8.4'te 240 test / 1809 doğrulama geçti; PHPStan ve PHPCS hatasız. Kural bozma deneyinde 7 kuralın 7'sinde ilgili testler kırıldı, geri yüklemeden sonra hepsi geçti. Tarayıcıda: rezervasyon sayfasındaki durum 5 saniyede bir JSON ile güncellendi; sunucu durdurulunca bölümün başında uyarı çıktı, menüdeki sayaç uyarı işareti gösterdi; sunucu açılınca uyarı kendiliğinden kalktı. |
| Değiştirilen / reddedilen | İlk kural bozma deneyinde yarı açık aralık sorgusu 0 test kırdı: çekirdek testleri sahte depoya taşırken JSON deposunun bu sorgusu testsiz kalmıştı. Sözleşme testi eklendi. JSON durum ucu ilk hâliyle oturumu uzatıyordu (10.11'deki hatanın tekrarı); `GET /api/` istekleri de işlem sayılmadı. |
| Dikkat edilecekler (12.11) | Süreç raporundaki eleştirmen grup geri bildirimleri ve ekip deposundaki yükleme PR bağlantıları ekip tarafından doldurulacak; rapor bunları uydurmaz. |

### 12.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Elle denemede bulunan iki hata

| Alan | İçerik |
| --- | --- |
| Amaç | Kaan Şahin'in uygulamayı elle denerken bulduğu iki hatanın kökünün bulunması, düzeltilmesi ve ödevin istediği gibi kayda geçirilmesi. |
| İstem özeti | "Çıkış günü giriş yapılabiliyordu, ama yapılamıyor; parola sıfırlama bağlantısı 60 dakika geçerli kalmıyor, hep geçerli kalıyor. Hataları ve nasıl düzelttiğimizi yeni bir md dosyasına kaydet." |
| Çıktı | Yeni [hata-kayitlari.md](hata-kayitlari.md) dosyası (belirti, yeniden üretme, kök neden, düzeltme, doğrulayan test). H-01: çıkış günü kuralı çalışıyordu; uygulamanın günlüğü ve veri dosyaları gösterdi ki çıkış günü girişi kabul edilmişti, sonraki deneme ise o geceyi tutan yeni rezervasyon yüzünden reddedilmişti. Asıl sorun, "müsait değil" yanıtının hangi gecenin dolu olduğunu söylememesiydi; dolu geceler artık önizlemede, JSON ucunda ve çakışma mesajında listeleniyor. H-02: parola sıfırlama sayfası bağlantıyı açılırken hiç denetlemiyordu; artık açılırken ve gönderilirken aynı denetim yapılıyor, geçersizse form yerine neden ve "Yeni bağlantı iste" düğmesi gösteriliyor (410). 4 yeni test. |
| Doğrulama | Testler önce yazıldı ve düzeltmeden önce kırıldıkları görüldü. Düzeltmeden sonra JSON deposunda 244 test / 1788 doğrulama (MySQL'e özel 7 test atlanır), MySQL 8.4'te 244 test / 1842 doğrulama geçti; PHPStan ve PHPCS hatasız. Geçici sunucuda: 16–19 sorgusu "Dolu gece: 16.11.2026, 17.11.2026" dedi, çıkış günü 18–20 müsait çıktı; geçerli sıfırlama bağlantısı formu ve geçerlilik sonunu gösterdi, bitiş geçmişe alınınca form yerine "süresi dolmuş" mesajı göründü. |
| Değiştirilen / reddedilen | H-02, 10.11 denetiminde yapay zekâ tarafından fark edilmiş ama "yalnızca raporlanacak" diye bırakılmıştı; kullanıcıyı doğrudan etkileyen bir hata ertelenmemeliydi. H-01'de kural yeniden yazılmadı (doğru çalışıyordu), yalnızca kullanıcıya gösterilen neden eklendi. |
| Dikkat edilecekler (12.11) | Hata kayıtlarındaki PR bağlantıları birleştirmeden sonra eklenecek. |

### 13.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Geçmiş hatalar ve kod denetimi

| Alan | İçerik |
| --- | --- |
| Amaç | Daha önce elle denerken bulunan hataların da hata kayıtlarına eklenmesi ve kodun hatalara karşı taranması (ödev 4. ve 7. bölüm). |
| İstem özeti | "Daha önceden bulduğum hataları da ekle ve bak bakalım kodlarda hata var mı." Ödev metni yeniden verildi. |
| Çıktı | Konuşma kayıtlarından 07–08.11'de bildirilen iki hata çıkarıldı ve tam kayıt olarak yazıldı: H-03 (sıfırlama e-postası görünmüyordu, issue #80, PR #81), H-04 (şikâyetin nereye düştüğü belli değildi, issue #82, PR #83). Uygulama gerçek veriye dokunmadan geçici bir veri klasörüyle çalıştırıldı ve otomatik tarandı: dört rolle 7332 sayfa isteği, 1351 form gönderimi, 23 yetki (başkasının kaydını değiştirme) denemesi. Yetki denemelerinin hepsi reddedildi. Bulunan ve düzeltilen hatalar: H-05 dizi değerinde PHP uyarısı ve dosya yolu, H-06 takvimde geçersiz ay, H-07 tekrar eklenebilen vergi ve uzun konaklama eşiği, H-08 sessizce varsayılana dönen seçimler, H-09 parola değişince açık kalan sıfırlama bağlantısı, H-10 şikâyette uyuşmayan ilan. Genel önlem: `Kernel` PHP uyarılarını istisnaya çevirir, `public/index.php` `display_errors` ayarını kapatır. 9 yeni test. |
| Doğrulama | Yeni testler düzeltmeler geri alınınca kırıldı, düzeltmelerle geçti. JSON deposunda 253 test / 1830 doğrulama (MySQL'e özel 7 test atlanır), MySQL 8.4'te 253 test / 1884 doğrulama geçti; PHPStan ve PHPCS hatasız. Tarama düzeltmeden sonra yeniden çalıştırıldı: sorun ve günlükte hata yok. |
| Değiştirilen / reddedilen | İlk yazılan uyarı yakalayıcı, `@` ile susturulmuş uyarıyı `error_reporting()` değerine bakarak ayırıyordu. PHPUnit test sırasında bu değeri düşürdüğü için testlerde uyarılar hiç yakalanmıyor ve kaybolacaktı; yeni testin kırılmasıyla fark edildi. Susturma, PHP 8'in `@` için bıraktığı düzeylere bakılarak ayırt edildi. |
| Dikkat edilecekler (13.11) | Hata kayıtlarındaki PR bağlantıları birleştirmeden sonra eklenecek. Yetki denemesi ve tarama betikleri depoya konmadı; yöntem hata kayıtlarında anlatıldı. |

### 13.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) · Oturum sayacı

| Alan | İçerik |
| --- | --- |
| Amaç | Oturum zaman aşımının kullanıcıya görünmesi: sayfanın en altında kalan süreyi gösteren sayaç (bonus: oturum zaman aşımı). |
| İstem özeti | "Sayfanın en altında 60 dakikalık bir sayaç olsun; sayfaya tıklayınca ve sayfa yenilenince sıfırlansın; sayaç bitince oturum zaman aşımına uğrasın." Tıklamanın sayfanın herhangi bir yeri mi yoksa yalnızca sayaç mı olduğu soruldu; kullanıcı "sayfada her tıklama" dedi. |
| Çıktı | Oturum süresi 30 dakikadan 60 dakikaya çıkarıldı (`config/app.php`). Giriş yapmış kullanıcıya sayfanın altında "Oturumun kapanmasına: 59:59" sayacı; son 5 dakikada renk değişir. Sayfa yenilenince sayaç sunucunun verdiği tam süreden başlar. Sayfada tıklama `POST /api/oturum` ile sunucuya bildirilir (en çok 10 saniyede bir, CSRF jetonuyla); sunucu son işlem zamanını yeniler ve kalan süreyi döndürür. Sayaç sıfıra inince `GET /api/oturum` ile sorulur (bu istek süreyi uzatmaz; başka sekmede işlem yapıldıysa sayaç ona göre düzelir); oturum bitmişse giriş sayfasına gidilir ve "Oturumunuz uzun süre işlem yapılmadığı için kapatıldı" uyarısı çıkar. Karar her zaman sunucudadır; kendiliğinden yenilenen bölümler süreyi yine uzatmaz. |
| Doğrulama | Yeni test `WebTest::testSessionCounterShowsTheTimeLeftAndAClickRestartsIt` (misafirde sayaç yok; 20. dakikada sorgu 2400 sn der ve süreyi uzatmaz; tıklama 3600 sn'ye döndürür; jetonsuz istek 419; 60. dakikada açık, 61. dakikada kapalı). Zaman aşımı testleri 60 dakikaya göre güncellendi. JSON deposunda 254 test / 1855 doğrulama (MySQL'e özel 7 test atlanır), MySQL 8.4'te 254 test / 1909 doğrulama; PHPStan ve PHPCS hatasız. Tarayıcıda: sayaç her saniye azaldı, boş bir yere tıklayınca 59:59'a döndü; deneme sunucusunda süre 1 dakikaya indirildiğinde sayaç 00:00 olunca giriş sayfasına gidildi ve uyarı göründü. |
| Değiştirilen / reddedilen | Yalnızca tarayıcıda sıfırlanan bir sayaç reddedildi: sunucudaki süre ilerlemeye devam eder, sayaç ile gerçek zaman aşımı birbirini tutmazdı. Bu yüzden tıklama sunucuya bildirilir. |
| Dikkat edilecekler (13.11) | Klavyeyle yazmak ya da sayfayı kaydırmak süreyi yenilemez (istenen: tıklama ve yenileme); form gönderilince yeni sayfa açıldığı için süre yine yenilenir. |

### 14.11.2026 · Kaan Şahin · Claude Code (Claude Opus 5.5) + Lovable · Arayüzün baştan yenilenmesi

| Alan | İçerik |
| --- | --- |
| Amaç | Arayüzün baştan sona modernleştirilmesi (Airbnb/Booking tarzı). |
| İstem özeti | Kullanıcının isteği: "Siteye erişip arayüzü baştan aşağı yenileyip modern hâle getir." Üç şey soruldu: tasarım kaynağı, tarz, simgeler. Kullanıcının seçimleri: Lovable (zaten bağlı), Airbnb/Booking tarzı, simgelerde emoji + CSS (ders kuralı: resim/ikon dosyası hazırlanmaz). |
| Çıktı | **Lovable:** mevcut prototip projesine tek bir tasarım isteği gönderildi (2,2 kredi). Lovable tasarım belirteçlerini (renk, köşe, gölge, yazı tipi, boşluk) üretti, ancak sayfaların yarısında derleme hatasıyla durdu. Bu nedenle yalnızca belirteçler alındı. **Bootstrap tarafı:** belirteçler `public/assets/app.css` dosyasına aktarıldı ve dosya yeniden yazıldı (beyaz zemin, mercan `#C93650`, Plus Jakarta Sans, 16/12 px köşe, yumuşak gölge). **Görünümler:** üst menü (vurgulu logo, baş harfli kullanıcı menüsü) ve alt bilgi (`views/layout.php`); ana sayfada hap biçimli arama çubuğu, tür kısayolları ve "Ev sahibi ol" çağrısı (`views/home/index.php`); ilan kartı (`partials/property_card.php`); türe göre renkli emoji yer tutucu (`partials/photo.php`); ilan sahibi yan menüsü ve yönetim sekmeleri (`partials/host_nav.php`, `partials/admin_nav.php`); hata sayfası (`errors/error.php`). Diğer sayfalar ortak sınıflar üzerinden yeni temayı aldı. PHP denetleyici ve servislerine dokunulmadı. |
| Doğrulama | Önce/sonra ekran görüntüleri alındı (müşteri, ilan sahibi, yönetici ve ziyaretçi olarak 20 sayfa). Tarayıcıda kontrol edilenler: canlı arama (8 → 2 sonuç), takvim ve bildirim sayacının kısmi yenilenmesi, oturum sayacı; konsolda hata yok. 375 px genişlikte yatay taşma yok. Renk kontrastları hesaplandı: metinler 4,6–7,7:1, form alanı kenarı 3,2:1. Ölçüm sırasında eski temadan kalan bir eksik bulundu ve düzeltildi: form alanı kenarı 1,6:1'di. Testler: JSON deposunda 254 test, PHPStan ve PHPCS hatasız, kural bozma deneyi 7/7. |
| Değiştirilen / reddedilen | Lovable'ın React/Tailwind kodu kullanılmadı (framework yasağı); derleme hatası veren sayfaları düzeltmek için ek kredi harcanmadı. Rezervasyonda "Tamamlandı" rozeti mercan yerine mavi yapıldı, çünkü mercan uyarı gibi görünüyordu. `btn-success` düğmeleri de vurgu rengini aldı: eski temada iki renk zaten aynıydı ve "Kaydet/Filtrele" ana eylemdir. `DemoSeederTest` yer tutucu sınıfını tam metin olarak arıyordu; tür sınıfı eklendiği için sınama düzenli ifadeye çevrildi, testin amacı (fotoğrafı olmayan ilanda emoji) korundu. |
| Dikkat edilecekler (14.11) | Bootstrap ve yazı tipi eskiden olduğu gibi CDN'den yüklenir. İnternet yoksa sayfa stilsiz görünür; sunumdan önce bağlantı kontrol edilmeli. Ekip deposu paketleri bu değişiklik için henüz yeniden üretilmedi. |

### 16–19.11.2026 · Kaan Şahin · (araç ve model kaydedilmedi) · Aşama 2 ve Dönem Projesi şartları denetimi (form koruma, saat bağımlılığı, canlı arama parçaları, yerel Bootstrap ve belgeler)

| Alan | İçerik |
| --- | --- |
| Amaç | Aşama 2 ödev metninin (Bölüm 1–8) ve Dönem Projesi genel şartlarının (Bölüm 3 kısmi yenileme dahil) kod tabanında, görünümlerde, testlerde ve `paylasim/` paketlerinde doğrulanıp kalan eksiklerin giderilmesi. |
| İstem özeti | Ödevin 1–8. bölümleri ile 2 Ekim Dönem Projesi şartlar belgesi `src/` + `views/` + `docs/` + `paylasim/` dosyalarıyla karşılaştırıldı. |
| Çıktı | `views/host/pricing.php` (4 alt formda `$oldFor` ve `$unitSelect`), `HostController` + `views/host/photos.php` (seçili oda), `ReservationController` + `views/reservation/preview.php` (`kosullar` ve `odeme_sonucu`), `HostController` / `AdminController` + `views/reports/report.php` (hatalı tarih girdilerinin korunması), `views/admin/_users_table.php` + `views/admin/reviews.php` (`durum` alan hatası), `Kernel` + `views/property/_calendar.php` + `views/host/_reservations_table.php` (`clockNow` paylaşımı); ardından `PropertyController::searchFragment`, `ProfileController::toggleFavorite` ve `AdminController::usersFragment` içinde canlı arama parçalarının `donus` adresleri düzeltildi (`testLiveSearchFragmentsKeepPageReturnUrls`), Bootstrap 5.3.3 (`public/assets/bootstrap.min.css`, `public/assets/bootstrap.bundle.min.js`) yerel olarak projeye eklenerek dış CDN/font bağlantıları kaldırıldı (tamamen internetsiz çalışma, commit `d27a27e`), `docs/*` (dahil `docs/asama2-teslim-dokumani.md`) ve `paylasim/` paketleri güncellendi. |
| Doğrulama | PHPUnit (`255 test / 1896 doğrulama`, MySQL'e özel 7 test JSON kipinde atlandı), PHPStan seviye 6 (`261 dosya`, 0 hata) ve PHPCS PSR-12 (`261 dosya`, 0 hata) çalıştırıldı. |

### 16.11.2026 · Utku Camuzcu · (araç ve model kaydedilmedi) · Katman İncelemesi (`1-utku`: Altyapı, HTTP Çekirdeği, Container)

| Alan | İçerik |
| --- | --- |
| Amaç | Ekip deposuna yüklenecek altyapı ve HTTP çekirdeği paketinin (`1-utku`, 4 commit) okunması ve doğrulanması. |
| İncelenen dosyalar | `composer.json`, `config/app.php`, `public/index.php`, `src/Support/` (`DateRange`, `Money`, `FrozenClock`), `src/Core/` (`Kernel`, `Router`, `Request`, `Response`, `Session`, `Csrf`, `Auth`, `View`, `Container`), `tests/Unit/ArchitectureTest.php`. |
| Doğrulama ve notlar | Tek giriş noktası (`public/index.php`), PSR-4 yükleme, CSRF jetonu, rota bazlı erişim kontrolü (`Kernel::dispatch`), oturum zaman aşımı (`60 dk`) ve `Container::repository()` soyutlaması incelendi. `Kernel` içindeki arka plan isteklerinin (`/parca/` ve `GET /api/`) oturum süresini uzatmaması ve `clockNow` paylaşımının testlerde `FrozenClock` ile uyumu doğrulandı. |

### 16.11.2026 · Onur Akbalık · (araç ve model kaydedilmedi) · Katman İncelemesi (`2-onur`: Modeller, Repository Arayüzleri, JSON Motoru)

| Alan | İçerik |
| --- | --- |
| Amaç | Ekip deposuna yüklenecek model, istisna, Repository arayüzleri, JSON deposu ve eşzamanlılık testleri paketinin (`2-onur`, 4 commit) okunması ve doğrulanması. |
| İncelenen dosyalar | `src/Model/*`, `src/Exception/*`, `src/Repository/*Interface.php`, `src/Repository/Json/` (`JsonDatabase`, `JsonSchema`, `JsonReservationRepository`, `JsonTransactionManager`, `JsonDataSnapshot`), `tests/Support/InMemory/*`, `tests/Concurrency/ParallelReservationTest.php`, `tests/Integration/ReservationRepositoryContractTest.php`. |
| Doğrulama ve notlar | `JsonDatabase::transaction` içinde `flock(LOCK_EX)` kilidi, `.tmp-` geçici dosya + `.journal.json` günlüğü + atomik `rename()`, `JsonReservationRepository::findOverlapping` içindeki yarı açık aralık kesişimi (`check_in < out && in < check_out`), `updateStatusIf` koşullu güncellemesi ve `UNIQUE(unit_id, night_date)` kısıtı incelenip testlerle doğrulandı. |

### 16.11.2026 · İrem Ablak · (araç ve model kaydedilmedi) · Katman İncelemesi (`3-irem`: Çekirdek Servisler ve Birim Testleri)

| Alan | İçerik |
| --- | --- |
| Amaç | Ekip deposuna yüklenecek fiyatlandırma, iade, çakışma önleme ve rezervasyon yaşam döngüsü servislerinin (`3-irem`, 4 commit) okunması ve doğrulanması. |
| İncelenen dosyalar | `src/Service/BookingConflictService.php`, `src/Service/ReservationService.php`, `src/Service/PricingService.php` (`Pricing/` stratejileri), `src/Service/RefundService.php` (`Refund/` stratejileri), `src/Service/ReservationStateMachine.php` (`State/` durumları), `src/Service/AuthService.php`, `src/Service/PhotoService.php`, `tests/Unit/Service/*`. |
| Doğrulama ve notlar | Çakışma karar kuralının tek kopya olarak `BookingConflictService` içinde toplanması, süresi dolan bekletmelerin `isBlocking` ile anlık düşmesi (*lazy expiry*), Strategy desenli gecelik fiyat/iade hesabı ve State desenli durum geçişlerinde gecelerin aynı işlem içinde serbest bırakılması incelendi; sahte depolu birim testleri (`BookingConflictServiceTest`, `PricingServiceTest`) doğrulandı. |

### 07.12.2026 · Kaan Şahin · Google Chrome (model kaydedilmedi) · QA testi ve 4 hatanın düzeltilmesi

| Alan | İçerik |
| --- | --- |
| Amaç | Yerel geliştirme sunucusunda (`http://127.0.0.1:8080`) tüm kullanıcı rolleriyle uçtan uca tarayıcı testi yapılması ve bulunan hataların giderilmesi ([tarayici-test-raporu.md](tarayici-test-raporu.md)). |
| Bulunan ve düzeltilen hatalar | (1) `views/property/show.php` ve `views/host/calendar.php` içinde takvim kısmi yenileme adreslerinin `e()` ile kaçışlanmasından kaynaklanan `&amp;` hatası `json_encode` ile giderildi (ay gezintisi ve ilan sahibi fiyat görünümü korundu). (2) `views/layout.php` içine `<link rel="icon" href="data:,">` eklenerek `/favicon.ico` 404 hatası kapatıldı. (3) `views/property/search.php` içinde canlı arama yanıtıyla `#arama-ozeti`, `#filtre-temizle` ve `history.replaceState` senkronize edildi. (4) `views/profile/edit.php` parola formuna gizli `autocomplete="username"` alanı eklendi. |
| Doğrulama | Düzeltme sonrası canlı Chrome tarayıcısında 5/5 yeniden doğrulama geçti; PHPUnit **255 test / 1904 doğrulama** (`7 Skipped` Aşama 3 MySQL testleri), PHPStan Seviye 6 (`261 dosya`, 0 hata) ve PHPCS PSR-12 (`261 dosya`, 0 hata) ile doğrulandı. |
