# EvOtel Tarayıcı Test (QA) ve Hata Raporu

- **Proje:** Proje 12 — EvOtel (Otel / Kiralık Ev Rezervasyon Sistemi, Aşama 2 — JSON Depo)
- **Test Tarihi:** 07.12.2026
- **Test Ortamı:** Google Chrome (DevTools) + Yerel PHP 8.3.28 geliştirme sunucusu (`http://127.0.0.1:8080`)
- **Kapsam:** 6 / 6 akış tamamlandı (Ziyaretçi, Müşteri, Parola Sıfırlama, İlan Sahibi, Yönetici, 375 px Mobil Görünüm)

---

## 1. Tespit Edilen Hatalar ve İyileştirme Noktaları

### 1. [YÜKSEK] Takvim AJAX Yenileme URL'lerinde `&amp;` Çift Kaçış Hatası

- **Etkilenen URL'ler:**
  - İlan detay sayfası: `/ilan/{id}` (ör. `/ilan/1?ay=2027-01&birim=2&giris=2026-12-20&cikis=2026-12-22&kisi=2`)
  - İlan sahibi takvim sayfası: `/panel/takvim`
- **Kaynak Dosya / Satır:**
  - `views/property/show.php` (satır 117)
  - `views/host/calendar.php` (satır 55)
- **Yeniden Üretme Adımları:**
  1. `/ilan/1?birim=2` sayfasını açıp **Sonraki ay (`›`)** ile Ocak 2027 (`ay=2027-01`) ayına geçin ve 5 saniye bekleyin.
  2. `ayse@evotel.test` ile giriş yapıp `/panel/takvim` sayfasını açın ve 5 saniye bekleyin.
- **Gözlenen Hata:**
  - Satır içi `<script>` bloğu `bolumIstegi(...)` çağrısında URL'yi `e($view->url(...))` ile HTML-kaçışlı yazdığı için tarayıcı `&` yerine `&amp;` gönderiyor:
    - `GET /parca/takvim?birim=2&amp;ay=2027-01`
    - `GET /parca/takvim?birim=1&amp;ay=2026-12&amp;fiyat=1`
  - PHP `$_GET['ay']` ve `$_GET['fiyat']` yerine `$_GET['amp;ay']` ve `$_GET['amp;fiyat']` alıyor.
  - **Etki (`/ilan/{id}`):** Başka bir aya geçildiğinde 5 saniyelik yenileme takvimi kendiliğinden mevcut aya (`Aralık 2026`) geri döndürüyor.
  - **Etki (`/panel/takvim`):** Ay geçişi aynı şekilde sıfırlanıyor ve `fiyat=1` parametresi kaybolduğu için hücrelerdeki gecelik fiyatlar ekrandan siliniyor.
- **Beklenen Davranış & Çözüm:**
  - `<script>` içindeki URL'lerde HTML kaçışı (`e()`) yerine `json_encode($view->url(...), JSON_UNESCAPED_SLASHES)` kullanılmalı ve `WebTest` içine regresyon testi eklenmeli.

---

### 2. [DÜŞÜK] Eksik `favicon.ico` Nedeniyle 404 Konsol ve Ağ Hatası

- **Etkilenen URL:** `GET /favicon.ico` (tüm sayfalar)
- **Kaynak Dosya:** `views/layout.php` (`<head>` bölümü)
- **Gözlenen Hata:** Tarayıcı her sayfa yüklemesinde `/favicon.ico` istiyor; sunucu `404 Not Found` döndürdüğü için konsolda `Failed to load resource: the server responded with a status of 404` hatası oluşuyor.
- **Beklenen Davranış & Çözüm:** Ders kuralına (*"Resim, ikon veya çizim dosyası hazırlanmaz"*) uygun olarak yeni görsel/ikon dosyası eklemeden `views/layout.php` içine `<link rel="icon" href="data:,">` eklenmeli.

---

### 3. [DÜŞÜK / UX] `/ara` Canlı Aramada Üst Özet Metni ve "Filtreleri temizle" Bağlantısı Güncellenmiyor

- **Etkilenen URL:** `/ara?konum=Antalya&giris=2026-12-20&cikis=2026-12-22&kisi=2`
- **Kaynak Dosya / Satır:** `views/property/search.php` (satır 103 ve 134)
- **Yeniden Üretme Adımları:**
  1. `Antalya` filtresiyle `/ara` sayfasını açın.
  2. "Konum / Şehir" kutusuna canlı arama ile `Trabzon` yazın.
- **Gözlenen Hata:** İlan kartları anında `Karadeniz Otel` (Trabzon) olarak güncelleniyor; ancak başlık altındaki özet metni (`Antalya · 20.12.2026 – 22.12.2026 · 2 kişi`) ve **Filtreleri temizle** bağlantısı eski konumu (`Antalya`) göstermeye devam ediyor.
- **Beklenen Davranış & Çözüm:** Canlı arama sonuçları güncellendiğinde özet metni ve filtre temizleme bağlantısı (veya `history.replaceState` ile adres satırı) eşzamanlı güncellenmeli.

---

### 4. [BİLGİ / Erişilebilirlik] `/profil` Sayfasında Chrome Parola Formu Uyarısı

- **Etkilenen URL:** `/profil`
- **Kaynak Dosya / Satır:** `views/profile/edit.php` (satır 52–57)
- **Gözlenen Uyarı:** Chrome konsolunda `[DOM] Password forms should have (optionally hidden) username fields for accessibility` uyarısı düşüyor.
- **Beklenen Davranış & Çözüm:** Parola değiştirme formuna gizli `autocomplete="username"` alanı eklenmeli.

---

## 2. Test Edilen Tüm Akışların Özeti (1–6)

| # | Test Akışı | Sonuç | Özet |
| :---: | --- | :---: | --- |
| **1** | **Misafir / Genel Akışlar & Yerel Varlıklar** | Kısmen Başarılı | `/assets/bootstrap.min.css`, `/assets/app.css` ve `/assets/bootstrap.bundle.min.js` `200 OK`; harici CDN isteği 0. Arama, filtreler, geçersiz tarih doğrulaması (`Çıkış tarihi giriş tarihinden sonra olmalıdır.`) ve `/api/musaitlik` fiyat dökümü (`4.290,00 TL`) geçti. **Bug #1** (takvim ay geçişi) ve **Bug #2** (`favicon.ico` 404) tespit edildi. |
| **2** | **Müşteri Akışları (`ali@evotel.test`)** | **Başarılı** | Giriş, `#oturum-sayaci`, `POST /api/oturum`, bildirim rozeti, sayfa yenilemesiz AJAX favori (`POST /favori/2`) ve `/favoriler` çalıştı. Uçtan uca rezervasyon döngüsü (`/ilan/1` → `/rezervasyon/onizleme` → simüle ödeme `2.860,00 TL` → `/rezervasyon/RZ-20261207-2ENX14` canlı JSON durum güncellemesi → iade önizlemeli iptal `%100` / `2.860,00 TL` → `İptal Edildi`) sorunsuz tamamlandı. `/rezervasyonlarim`, `/profil`, `/bildirimler`, `/sikayet`, `/sikayetlerim` ve çıkış hatasız çalıştı. |
| **3** | **Parola Sıfırlama & `/posta-kutusu`** | **Başarılı** | `/parola-sifirla` üzerinden `ali@evotel.test` için sıfırlama talebi oluşturuldu → `/posta-kutusu` içinde e-posta açıldı → `/parola-sifirla/{token}` ("Yeni parola") sayfası hatasız açıldı. |
| **4** | **İlan Sahibi Akışları (`ayse@evotel.test`)** | Kısmen Başarılı | `/panel`, `/panel/ilanlar`, `/panel/ilan/1`, `/odalar`, `/fotograflar`, `/rezervasyonlar` hatasız yüklendi. `/panel/ilan/1/fiyat` geçersiz sezon tarihinde **HTTP 422** ile hata mesajı gösterip girilen tüm değerleri korudu; `/panel/rapor` ters tarih aralığında hata gösterip değerleri korudu. **`/panel/takvim` Bug #1 nedeniyle başarısız.** Çıkış sorunsuz. |
| **5** | **Yönetici Akışları (`yonetici@evotel.test`)** | **Başarılı** | `/yonetim`, `/yonetim/kullanicilar` (canlı arama `GET /parca/kullanicilar?q=ayse&rol=&durum=` `200 OK`, 1 eşleşen satır), `/yonetim/ilanlar` (8 ilan), `/yonetim/sikayetler`, `/yonetim/yorumlar`, `/yonetim/rapor` (`csv=1` 33 satır UTF-8 CSV + ters tarih doğrulaması), `/yonetim/denetim` (20 kayıt) ve çıkış hatasız çalıştı. |
| **6** | **Mobil Görünüm (`375 × 812 px`)** | **Başarılı** | `/`, `/ara` ve `/ilan/1` sayfalarının tamamında `scrollWidth === innerWidth === 375` (0 yatay taşma), `.navbar-toggler` görünür; `/ilan/1` oda tablosu `.tablo-panel` (`overflow-x: auto`) içinde sayfa genişliğini bozmadan kaydırılıyor. |

---

## 3. Düzeltme ve Yeniden Doğrulama Sonuçları (07.12.2026)

Yukarıdaki **4 bulgunun tamamı düzeltilmiş** ve hem otomatik araçlarla hem canlı Chrome tarayıcısında yeniden doğrulanmıştır:

| Bug | Yapılan Düzeltme | Canlı Chrome Doğrulama Sonucu |
| :---: | --- | :---: |
| **#1a** | `views/property/show.php` (satır 117): `e($view->url(...))` yerine `json_encode(..., JSON_UNESCAPED_SLASHES \| JSON_HEX_TAG \| JSON_THROW_ON_ERROR)` | **GEÇTİ** — `/ilan/1?birim=2&ay=2027-01` 6,5 sn boyunca 5 sn'lik yoklamalarda `Ocak 2027` üzerinde kaldı; istek `GET /parca/takvim?birim=2&ay=2027-01` (`200 OK`, `&amp;` yok). |
| **#1b** | `views/host/calendar.php` (satır 55): `json_encode(...)` ile ham `&` üretimi | **GEÇTİ** — `/panel/takvim?ilan=1&birim=1&ay=2027-01` çoklu 5 sn'lik yoklamalarda `Ocak 2027` ve `fiyat=1` modunu korudu; istek `GET /parca/takvim?birim=1&ay=2027-01&fiyat=1` (`200 OK`, `&amp;` yok). |
| **#2** | `views/layout.php` (`<head>`): `<link rel="icon" href="data:,">` eklendi | **GEÇTİ** — Tüm sayfalarda `/favicon.ico` için **0 adet 404**, **0 konsol hatası**. |
| **#3** | `views/property/search.php`: canlı arama yanıtında `#arama-ozeti`, `#filtre-temizle` ve `history.replaceState` güncellendi | **GEÇTİ** — `Antalya` → `Trabzon` canlı aramasında kartlar, özet metni (`Trabzon · 20.12.2026 – 22.12.2026 · 2 kişi · Tümü`), temizleme bağlantısı ve adres satırı anında güncellendi. |
| **#4** | `views/profile/edit.php`: parola formuna gizli `autocomplete="username"` alanı eklendi | **GEÇTİ** — `/profil` konsolunda `<no console messages found>` (0 erişilebilirlik uyarısı). |

### Otomatik Kalite Kapıları (Düzeltme Sonrası)
- **PHPUnit (`php vendor/bin/phpunit`):** **255 test, 1.904 doğrulama, 0 hata** (`7 Skipped` — Aşama 3 MySQL testleri); `WebTest` içine yeni regresyon doğrulamaları eklendi.
- **PHPStan Seviye 6 (`php vendor/bin/phpstan analyse --memory-limit=1G`):** **261 / 261 dosya — `[OK] No errors`**.
- **PHPCS PSR-12 (`php vendor/bin/phpcs`):** **261 / 261 dosya — 0 hata**.
