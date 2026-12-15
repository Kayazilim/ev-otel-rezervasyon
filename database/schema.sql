-- EvOtel birleşik şema (ders teslimi için tek dosya kopya).
-- Asıl kaynak database/migrations/001-006 dosyalarıdır; bu dosya onların sırayla birleştirilmiş halidir.
-- bin/migrate.php ile kurulumda KULLANILMAZ. phpMyAdmin "İçe aktar" veya `mysql < schema.sql` ile tek başına çalışır.
-- 005 bölümü DELIMITER $$ kullanır (mysql istemcisi ve phpMyAdmin destekler).

CREATE DATABASE IF NOT EXISTS evotel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE evotel;

-- ===== 001_kullanicilar.sql =====
-- Aşama 3 şeması (1/4): kullanıcılar ve oturum güvenliği
-- ER diyagramı: docs/tasarim.md bölüm 3. Tüm tablolar InnoDB (transaction + satır kilidi), utf8mb4.
-- Çalıştırma: php bin/migrate.php   (dosyalar ad sırasıyla bir kez uygulanır, schema_migrations tablosuna yazılır)

CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name    VARCHAR(50)  NOT NULL,
    last_name     VARCHAR(50)  NOT NULL,
    email         VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,                       -- password_hash() çıktısı; parola düz metin saklanmaz
    role          ENUM('musteri', 'ilan_sahibi', 'yonetici') NOT NULL,
    status        ENUM('aktif', 'kisitli') NOT NULL DEFAULT 'aktif',
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NFR-15: art arda hatalı girişte geçici kilit (e-posta başına tek satır)
CREATE TABLE login_attempts (
    email          VARCHAR(254) NOT NULL,
    failed_count   INT UNSIGNED NOT NULL DEFAULT 0,
    last_failed_at DATETIME NOT NULL,
    locked_until   DATETIME NULL,
    PRIMARY KEY (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FR-04: tek kullanımlık parola sıfırlama jetonu; yalnızca SHA-256 özeti saklanır
CREATE TABLE password_reset_tokens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at    DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reset_token_hash (token_hash),
    KEY ix_reset_user (user_id),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 002_ilanlar.sql =====
-- Aşama 3 şeması (2/4): ilanlar, birimler, olanaklar, fotoğraflar, takvim ve fiyat kuralları

CREATE TABLE properties (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id            INT UNSIGNED NOT NULL,
    name                VARCHAR(120) NOT NULL,
    type                ENUM('otel', 'kiralik_ev') NOT NULL,
    description         TEXT NOT NULL,
    address             VARCHAR(255) NOT NULL,
    city                VARCHAR(60)  NOT NULL,
    booking_mode        ENUM('aninda', 'onayli') NOT NULL,
    cancellation_policy ENUM('esnek', 'orta', 'kati') NOT NULL,
    status              ENUM('taslak', 'aktif', 'pasif', 'kaldirildi') NOT NULL DEFAULT 'taslak',
    PRIMARY KEY (id),
    KEY ix_properties_owner (owner_id),
    KEY ix_properties_status_city (status, city),
    CONSTRAINT fk_properties_owner FOREIGN KEY (owner_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rezerve edilebilir birim: otelde oda, kiralık evde evin kendisi (SRS 4.1)
CREATE TABLE bookable_units (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id INT UNSIGNED NOT NULL,
    name        VARCHAR(60) NOT NULL,
    room_type   ENUM('tek_kisilik', 'cift_kisilik', 'aile', 'suit', 'mustakil_ev', 'daire') NOT NULL,
    capacity    TINYINT UNSIGNED NOT NULL,
    base_price  DECIMAL(10, 2) NOT NULL,                       -- gecelik taban fiyat (TL)
    status      ENUM('aktif', 'pasif') NOT NULL DEFAULT 'aktif',
    PRIMARY KEY (id),
    UNIQUE KEY uq_units_property_name (property_id, name),
    CONSTRAINT fk_units_property FOREIGN KEY (property_id) REFERENCES properties (id),
    CONSTRAINT ck_units_capacity CHECK (capacity >= 1),
    CONSTRAINT ck_units_price CHECK (base_price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE amenities (
    id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(60) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_amenities_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Çoka-çok ara tablo (1NF: olanak listesi tek sütunda tutulmaz)
CREATE TABLE property_amenities (
    property_id INT UNSIGNED NOT NULL,
    amenity_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (property_id, amenity_id),
    KEY ix_pa_amenity (amenity_id),
    CONSTRAINT fk_pa_property FOREIGN KEY (property_id) REFERENCES properties (id) ON DELETE CASCADE,
    CONSTRAINT fk_pa_amenity FOREIGN KEY (amenity_id) REFERENCES amenities (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FR-46: dosya web kökü dışında, adı rastgele; unit_id doluysa fotoğraf o odaya aittir
CREATE TABLE photos (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id INT UNSIGNED NOT NULL,
    unit_id     INT UNSIGNED NULL,
    file_name   VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime_type   VARCHAR(50) NOT NULL,
    size_bytes  INT UNSIGNED NOT NULL,
    sort_order  INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_photos_file (file_name),
    KEY ix_photos_property (property_id, sort_order),
    CONSTRAINT fk_photos_property FOREIGN KEY (property_id) REFERENCES properties (id),
    CONSTRAINT fk_photos_unit FOREIGN KEY (unit_id) REFERENCES bookable_units (id),
    CONSTRAINT ck_photos_size CHECK (size_bytes > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Takvim istisnası: kapalı gün veya o güne özel fiyat (FR-25)
CREATE TABLE calendar_entries (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    unit_id       INT UNSIGNED NOT NULL,
    `date`        DATE NOT NULL,
    status        ENUM('acik', 'kapali') NOT NULL,
    special_price DECIMAL(10, 2) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_calendar_unit_date (unit_id, `date`),
    CONSTRAINT fk_calendar_unit FOREIGN KEY (unit_id) REFERENCES bookable_units (id),
    CONSTRAINT ck_calendar_price CHECK (special_price IS NULL OR special_price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fiyat kuralları (Strategy deseni: sezon / hafta sonu / uzun konaklama). unit_id NULL: tüm birimler
CREATE TABLE price_rules (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id INT UNSIGNED NOT NULL,
    unit_id     INT UNSIGNED NULL,
    type        ENUM('sezon', 'hafta_sonu', 'uzun_konaklama') NOT NULL,
    name        VARCHAR(80) NOT NULL,
    start_date  DATE NULL,                                    -- yalnızca sezon
    end_date    DATE NULL,                                    -- yalnızca sezon (dahil)
    min_nights  SMALLINT UNSIGNED NULL,                       -- yalnızca uzun konaklama
    `value`     DECIMAL(10, 2) NOT NULL,
    value_type  ENUM('yuzde', 'sabit') NOT NULL,
    priority    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY ix_price_rules_property (property_id),
    CONSTRAINT fk_price_rules_property FOREIGN KEY (property_id) REFERENCES properties (id),
    CONSTRAINT fk_price_rules_unit FOREIGN KEY (unit_id) REFERENCES bookable_units (id),
    CONSTRAINT ck_price_rules_dates CHECK (start_date IS NULL OR end_date IS NULL OR end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vergi ve ek ücret kuralları (FR-29)
CREATE TABLE pricing_rules (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id INT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    type        ENUM('vergi', 'ek_ucret') NOT NULL,
    calc_method ENUM('yuzde', 'gecelik_sabit', 'rezervasyon_basina_sabit') NOT NULL,
    `value`     DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_pricing_rules_property (property_id),
    CONSTRAINT fk_pricing_rules_property FOREIGN KEY (property_id) REFERENCES properties (id),
    CONSTRAINT ck_pricing_rules_value CHECK (`value` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 003_rezervasyonlar.sql =====
-- Aşama 3 şeması (3/4): rezervasyon, geceler, fiyat kalemleri, ödemeler (çekirdek problem)

CREATE TABLE reservations (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_no      VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,   -- RZ-YYYYMMDD-XXXXXX
    customer_id         INT UNSIGNED NOT NULL,
    unit_id             INT UNSIGNED NOT NULL,
    check_in            DATE NOT NULL,                       -- yarı açık aralık [check_in, check_out)
    check_out           DATE NOT NULL,
    guest_count         TINYINT UNSIGNED NOT NULL,
    status              ENUM('beklemede', 'onaylandi', 'iptal_edildi', 'reddedildi', 'suresi_doldu', 'tamamlandi') NOT NULL,
    expires_at          DATETIME NULL,                       -- Beklemede bekletmesinin bitişi (BR-15)
    total_price         DECIMAL(10, 2) NOT NULL,             -- fiyat anlık görüntüsü (BR-16)
    cancellation_policy ENUM('esnek', 'orta', 'kati') NOT NULL, -- politika anlık görüntüsü (BR-29)
    idempotency_key     VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    contact_name        VARCHAR(100) NOT NULL,
    contact_phone       VARCHAR(20)  NOT NULL,
    note                VARCHAR(500) NULL,
    cancel_reason       TEXT NULL,
    cancelled_at        DATETIME NULL,
    refund_amount       DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    created_at          DATETIME NOT NULL,
    updated_at          DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reservations_no (reservation_no),
    UNIQUE KEY uq_reservations_idempotency (idempotency_key),   -- A4: çift gönderimde tek kayıt
    UNIQUE KEY uq_reservations_id_unit (id, unit_id),           -- reservation_nights bileşik FK hedefi
    KEY ix_reservations_overlap (unit_id, status, check_in, check_out),
    KEY ix_reservations_customer (customer_id),
    KEY ix_reservations_hold (status, expires_at),
    CONSTRAINT fk_reservations_customer FOREIGN KEY (customer_id) REFERENCES users (id),
    CONSTRAINT fk_reservations_unit FOREIGN KEY (unit_id) REFERENCES bookable_units (id),
    CONSTRAINT ck_reservations_dates CHECK (check_out > check_in),
    CONSTRAINT ck_reservations_guests CHECK (guest_count >= 1),
    CONSTRAINT ck_reservations_money CHECK (total_price >= 0 AND refund_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Engelleyen geceler. UNIQUE(unit_id, night_date): aynı birimin aynı gecesi en fazla bir kez tutulabilir.
-- Uygulama kuralına ek olarak veritabanı düzeyinde çift rezervasyona karşı son savunmadır (SRS 4.5, 7.1).
-- unit_id 3NF'ye göre fazlalıktır (bilinçli istisna); tutarsızlığı (reservation_id, unit_id) bileşik FK'si önler.
CREATE TABLE reservation_nights (
    reservation_id INT UNSIGNED NOT NULL,
    unit_id        INT UNSIGNED NOT NULL,
    night_date     DATE NOT NULL,
    PRIMARY KEY (reservation_id, night_date),
    UNIQUE KEY uq_nights_unit_night (unit_id, night_date),
    KEY ix_nights_reservation_unit (reservation_id, unit_id),
    CONSTRAINT fk_nights_reservation FOREIGN KEY (reservation_id, unit_id) REFERENCES reservations (id, unit_id),
    CONSTRAINT fk_nights_unit FOREIGN KEY (unit_id) REFERENCES bookable_units (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fiyat dökümü kalemleri (gece, indirim (eksi), vergi, ek ücret). Toplamları reservations.total_price'a eşittir.
CREATE TABLE reservation_charges (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    type           ENUM('konaklama_gecesi', 'indirim', 'vergi', 'ek_ucret') NOT NULL,
    night_date     DATE NULL,                                -- yalnızca konaklama gecesi
    description    VARCHAR(255) NOT NULL,
    amount         DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_charges_reservation (reservation_id),
    CONSTRAINT fk_charges_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Simüle ödeme (FR-37) ve iadeler
CREATE TABLE payments (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    provider_ref   VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount         DECIMAL(10, 2) NOT NULL,
    refund_amount  DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    currency       CHAR(3) NOT NULL DEFAULT 'TRY',
    status         ENUM('beklemede', 'basarili', 'basarisiz', 'kismen_iade', 'iade_edildi') NOT NULL,
    created_at     DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_provider_ref (provider_ref),
    KEY ix_payments_reservation (reservation_id),
    CONSTRAINT fk_payments_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id),
    CONSTRAINT ck_payments_money CHECK (amount >= 0 AND refund_amount >= 0 AND refund_amount <= amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== 004_etkilesim.sql =====
-- Aşama 3 şeması (4/4): yorum, favori, bildirim, şikâyet ve denetim kaydı

-- Yorumun ilanı ayrı sütunda tutulmaz (3NF): reviews ⋈ reservations ⋈ bookable_units ile bulunur
CREATE TABLE reviews (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id    INT UNSIGNED NOT NULL,
    customer_id       INT UNSIGNED NOT NULL,
    rating            TINYINT UNSIGNED NOT NULL,
    comment           TEXT NOT NULL,
    moderation_status ENUM('yayinda', 'incelemede', 'gizlendi') NOT NULL DEFAULT 'yayinda',
    created_at        DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reviews_reservation (reservation_id),       -- BR-22: rezervasyon başına tek yorum
    KEY ix_reviews_customer (customer_id),
    CONSTRAINT fk_reviews_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id),
    CONSTRAINT fk_reviews_customer FOREIGN KEY (customer_id) REFERENCES users (id),
    CONSTRAINT ck_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE favorites (
    user_id     INT UNSIGNED NOT NULL,
    property_id INT UNSIGNED NOT NULL,
    added_at    DATETIME NOT NULL,
    PRIMARY KEY (user_id, property_id),
    KEY ix_favorites_property (property_id),
    CONSTRAINT fk_favorites_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_favorites_property FOREIGN KEY (property_id) REFERENCES properties (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    type       VARCHAR(40) NOT NULL,
    message    TEXT NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_notifications_user (user_id, is_read),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE complaints (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sender_id      INT UNSIGNED NOT NULL,
    property_id    INT UNSIGNED NULL,
    reservation_id INT UNSIGNED NULL,
    description    TEXT NOT NULL,
    status         ENUM('yeni', 'inceleniyor', 'cozuldu', 'reddedildi') NOT NULL DEFAULT 'yeni',
    admin_note     TEXT NULL,
    created_at     DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_complaints_status (status),
    CONSTRAINT fk_complaints_sender FOREIGN KEY (sender_id) REFERENCES users (id),
    CONSTRAINT fk_complaints_property FOREIGN KEY (property_id) REFERENCES properties (id),
    CONSTRAINT fk_complaints_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Denetim kaydı (FR-44): durum geçişleri ve yönetici işlemleri; actor_id sistem işlemlerinde NULL
CREATE TABLE audit_logs (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id    INT UNSIGNED NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id   INT UNSIGNED NOT NULL,
    action      VARCHAR(40) NOT NULL,
    old_value   TEXT NULL,
    new_value   TEXT NULL,
    reason      TEXT NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_audit_entity (entity_type, entity_id),
    KEY ix_audit_created (created_at),
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 005_gelismis.sql =====
-- Gelişmiş SQL nesneleri: görünümler, saklı yordam, tetikleyiciler ve zamanlanmış olay.
-- ER diyagramındaki 20 tabloya DOKUNMAZ (tablo/sütun eklenmez); yalnızca onların üstünde nesneler tanımlar.
-- Açıklamalar: docs/veritabani.md "Gelişmiş SQL nesneleri". Tetikleyiciler uygulama kurallarının kopyası değil,
-- ek bir güvenlik ağıdır (CLAUDE.md 2. bölüm: üç katmanlı korumanın yerine geçmez, onu tamamlar).
-- Komutlar DELIMITER ile yazılmıştır; mysql istemcisi, phpMyAdmin ve bin/migrate.php (Migrator) aynı biçimi okur.

-- ===== Görünümler (yalnızca SELECT; türetilmiş veri saklanmaz, her sorguda hesaplanır) =====

-- Rezervasyon + birim + ilan + şehir + müşteri adı (4 tablo JOIN)
CREATE OR REPLACE VIEW v_rezervasyon_detay AS
SELECT r.id AS reservation_id, r.reservation_no, r.status, r.check_in, r.check_out,
       DATEDIFF(r.check_out, r.check_in) AS nights, r.guest_count, r.total_price, r.refund_amount,
       r.cancellation_policy, r.created_at,
       u.id AS unit_id, u.name AS unit_name, u.room_type,
       pr.id AS property_id, pr.name AS property_name, pr.city, pr.owner_id,
       c.id AS customer_id, CONCAT(c.first_name, ' ', c.last_name) AS customer_name
FROM reservations r
JOIN bookable_units u ON u.id = r.unit_id
JOIN properties pr ON pr.id = u.property_id
JOIN users c ON c.id = r.customer_id;

-- Rezervasyon başına tahsilat (BR-30 ile aynı tanım: yalnızca basarili, kismen_iade, iade_edildi ödemeler sayılır)
CREATE OR REPLACE VIEW v_odeme_ozet AS
SELECT r.id AS reservation_id, r.reservation_no, r.status AS reservation_status, r.total_price,
       COUNT(p.id) AS payment_count,
       COALESCE(SUM(CASE WHEN p.status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN p.amount ELSE 0 END), 0) AS paid_amount,
       COALESCE(SUM(CASE WHEN p.status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN p.refund_amount ELSE 0 END), 0) AS refunded_amount,
       COALESCE(SUM(CASE WHEN p.status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN p.amount - p.refund_amount ELSE 0 END), 0) AS net_amount
FROM reservations r
LEFT JOIN payments p ON p.reservation_id = r.id
GROUP BY r.id, r.reservation_no, r.status, r.total_price;

-- İlan başına özet. Dönemsizdir (tüm zamanlar). total_revenue = BR-30 net gelir formülünün dönemsiz hâli:
-- ilanın tüm rezervasyonlarındaki tahsil edilen ödemeler eksi iadeler. avg_rating/review_count yalnızca "yayinda" yorumlardır.
CREATE OR REPLACE VIEW v_ilan_ozet AS
SELECT pr.id AS property_id, pr.name AS property_name, pr.city, pr.owner_id, pr.status AS property_status,
       COALESCE(uc.unit_count, 0) AS unit_count,
       COALESCE(rc.reservation_count, 0) AS reservation_count,
       COALESCE(rv.review_count, 0) AS review_count,
       rv.avg_rating AS avg_rating,
       COALESCE(rev.total_revenue, 0) AS total_revenue
FROM properties pr
LEFT JOIN (
    SELECT property_id, COUNT(*) AS unit_count FROM bookable_units GROUP BY property_id
) uc ON uc.property_id = pr.id
LEFT JOIN (
    SELECT u.property_id, COUNT(*) AS reservation_count
    FROM reservations r JOIN bookable_units u ON u.id = r.unit_id
    GROUP BY u.property_id
) rc ON rc.property_id = pr.id
LEFT JOIN (
    SELECT u.property_id, COUNT(*) AS review_count, ROUND(AVG(v.rating), 2) AS avg_rating
    FROM reviews v
    JOIN reservations r ON r.id = v.reservation_id
    JOIN bookable_units u ON u.id = r.unit_id
    WHERE v.moderation_status = 'yayinda'
    GROUP BY u.property_id
) rv ON rv.property_id = pr.id
LEFT JOIN (
    SELECT u.property_id, SUM(p.amount - p.refund_amount) AS total_revenue
    FROM payments p
    JOIN reservations r ON r.id = p.reservation_id
    JOIN bookable_units u ON u.id = r.unit_id
    WHERE p.status IN ('basarili', 'kismen_iade', 'iade_edildi')
    GROUP BY u.property_id
) rev ON rev.property_id = pr.id;

DELIMITER $$

-- ===== Saklı yordam: doluluk ve gelir raporu =====
-- database/sorgular/doluluk-gelir-raporu.sql ile aynı iki sonuç kümesini döndürür:
--   1) rezervasyon başına ödenen ve iade (ReportService/reportRows ile aynı satırlar)
--   2) ilan başına rezervasyon, dolu gece ve net gelir (BR-30)
-- Dönem yarı açıktır: [p_baslangic, p_bitis). p_ilan_sahibi NULL ise tüm ilanlar.
DROP PROCEDURE IF EXISTS sp_doluluk_gelir_raporu$$
CREATE PROCEDURE sp_doluluk_gelir_raporu(IN p_baslangic DATE, IN p_bitis DATE, IN p_ilan_sahibi INT UNSIGNED)
    READS SQL DATA
    SQL SECURITY INVOKER
BEGIN
    IF p_baslangic IS NULL OR p_bitis IS NULL OR p_bitis <= p_baslangic THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rapor dönemi geçersiz: bitiş, başlangıçtan sonra olmalı';
    END IF;

    SELECT r.id, r.reservation_no, pr.name AS ilan, u.name AS birim, r.status, r.check_in, r.check_out,
           COALESCE(SUM(CASE WHEN p.status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN p.amount ELSE 0 END), 0) AS odenen,
           COALESCE(SUM(CASE WHEN p.status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN p.refund_amount ELSE 0 END), 0) AS iade
    FROM reservations r
    JOIN bookable_units u ON u.id = r.unit_id
    JOIN properties pr ON pr.id = u.property_id
    LEFT JOIN payments p ON p.reservation_id = r.id
    WHERE r.check_in < p_bitis AND r.check_out > p_baslangic
      AND (p_ilan_sahibi IS NULL OR pr.owner_id = p_ilan_sahibi)
    GROUP BY r.id, r.reservation_no, pr.name, u.name, r.status, r.check_in, r.check_out
    ORDER BY r.id;

    SELECT pr.id, pr.name AS ilan,
           COUNT(DISTINCT CASE WHEN r.check_in >= p_baslangic AND r.check_in < p_bitis THEN r.id END) AS rezervasyon,
           COALESCE(SUM(CASE WHEN r.status IN ('onaylandi', 'tamamlandi')
                             THEN DATEDIFF(LEAST(r.check_out, p_bitis), GREATEST(r.check_in, p_baslangic)) END), 0) AS dolu_gece,
           COALESCE(SUM(CASE WHEN r.check_in >= p_baslangic AND r.check_in < p_bitis THEN o.odenen - o.iade END), 0) AS net_gelir
    FROM properties pr
    JOIN bookable_units u ON u.property_id = pr.id
    LEFT JOIN reservations r ON r.unit_id = u.id AND r.check_in < p_bitis AND r.check_out > p_baslangic
    LEFT JOIN (
        SELECT reservation_id,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN amount ELSE 0 END) AS odenen,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN refund_amount ELSE 0 END) AS iade
        FROM payments
        GROUP BY reservation_id
    ) o ON o.reservation_id = r.id
    WHERE (p_ilan_sahibi IS NULL OR pr.owner_id = p_ilan_sahibi)
    GROUP BY pr.id, pr.name
    ORDER BY pr.id;
END$$

-- ===== Tetikleyiciler (ek güvenlik ağı; uygulamanın normal akışında tetiklenmez) =====

-- Durum makinesi (CLAUDE.md 5. bölüm): son durumdan çıkış ve izin tablosunda olmayan geçiş reddedilir.
-- İzin: beklemede -> onaylandi, reddedildi, iptal_edildi, suresi_doldu; onaylandi -> iptal_edildi, tamamlandi.
-- Durumu değiştirmeyen güncelleme serbesttir: uygulama iade/iptal alanlarını (cancelled_at, refund_amount vb.) durum geçişiyle
-- BİRLİKTE yazar; aynı durumda kalan güncellemeler (ör. updated_at, iade alanı düzeltmesi) bilinçli olarak engellenmez.
DROP TRIGGER IF EXISTS trg_reservations_bu_durum$$
CREATE TRIGGER trg_reservations_bu_durum BEFORE UPDATE ON reservations
FOR EACH ROW
BEGIN
    IF NEW.status <> OLD.status THEN
        IF NOT (
            (OLD.status = 'beklemede' AND NEW.status IN ('onaylandi', 'reddedildi', 'iptal_edildi', 'suresi_doldu'))
            OR (OLD.status = 'onaylandi' AND NEW.status IN ('iptal_edildi', 'tamamlandi'))
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Geçersiz rezervasyon durum geçişi (son durum değişmez)';
        END IF;
    END IF;
END$$

-- BR-16: rezervasyon tutarı fiyat anlık görüntüsüdür; kurallar sonradan değişse de total_price değişmez.
DROP TRIGGER IF EXISTS trg_reservations_bu_fiyat$$
CREATE TRIGGER trg_reservations_bu_fiyat BEFORE UPDATE ON reservations
FOR EACH ROW
BEGIN
    IF NOT (NEW.total_price <=> OLD.total_price) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rezervasyon toplam tutarı değiştirilemez (fiyat anlık görüntüsü)';
    END IF;
END$$

-- İlanlar fiziksel silinmez (durum = kaldirildi). Bu tetikleyici KAZARA fiziksel silmeye karşı korumadır, kesin engel değildir:
-- FOREIGN_KEY_CHECKS = 0 iken ya da silme bir CASCADE/SET NULL zinciriyle tetiklenirse atlanır. Bakım işlemleri (örnek veri/yedek yükleme, test boşaltma)
-- FOREIGN_KEY_CHECKS = 0 ile çalışır ve bu tetikleyiciye takılmaz; denetim açıkken (normal oturum) DELETE reddedilir.
DROP TRIGGER IF EXISTS trg_properties_bd_silme$$
CREATE TRIGGER trg_properties_bd_silme BEFORE DELETE ON properties
FOR EACH ROW
BEGIN
    IF @@SESSION.foreign_key_checks = 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'İlanlar fiziksel silinemez; durumu kaldirildi yapılır';
    END IF;
END$$

-- ===== Zamanlanmış olay: günlük temizlik =====
-- Yalnızca eskiyen yardımcı kayıtları siler: süresi geçmiş veya kullanılmış parola sıfırlama jetonları ve
-- kilidi biteli 1 günden fazla olan giriş denemesi satırları. Rezervasyon durumlarına DOKUNMAZ
-- (denetim kaydı, bildirim ve iade uygulamadadır; bin/gorev.php yapar). Çalışması için event_scheduler = ON gerekir.
-- NOW() sunucunun saat dilimine bağlıdır (uygulamanın Europe/Istanbul saatinden farklı olabilir); eşikler saat farkından etkilenmeyecek
-- kadar gevşektir (1 gün). Test veritabanlarında (adı _test ile biter) olay DISABLE edilir (tests/Support/AppTestCase.php).
DROP EVENT IF EXISTS ev_temizlik$$
CREATE EVENT ev_temizlik
    ON SCHEDULE EVERY 1 DAY
    ENABLE
    COMMENT 'Eskiyen parola sıfırlama jetonları ve bitmiş giriş kilitleri temizlenir'
DO
BEGIN
    DELETE FROM password_reset_tokens WHERE expires_at < NOW() OR used_at IS NOT NULL;
    DELETE FROM login_attempts WHERE locked_until IS NOT NULL AND locked_until < NOW() - INTERVAL 1 DAY;
END$$

DELIMITER ;

-- ===== 006_analiz_indeksleri.sql =====
-- Yönetici analizi sorguları için indeks. ER diyagramına (tablo/sütun/PK/FK/UK/ENUM) DOKUNMAZ; yalnızca ek indeks.
-- Gerekçe ve EXPLAIN önce/sonra: docs/veritabani.md "Analiz indeksleri".
--
-- ix_reservations_checkin (check_in, status, unit_id, customer_id): "girişi [başlangıç, bitiş) aralığında" olan
-- rezervasyonları okuyan analiz sorguları. check_in ile başlayan indeks yoktu; ix_reservations_overlap (unit_id, ...) ve
-- ix_reservations_customer tarih aralığına yaramadığı için müşteri segmenti sorgusu tam tablo taraması yapıyordu.
--   - database/sorgular/analiz-musteri-segmenti.sql  (WHERE check_in aralığı; status, customer_id kapsanır -> range + kapsayan indeks)
--   - database/sorgular/analiz-iptal-ret-orani.sql   (check_in aralığı + status)
--   - database/sorgular/analiz-aylik-trend.sql       (her ay için check_in aralığı)
-- Sütun sırası: aralık sütunu (check_in) başta; status, unit_id, customer_id kapsayıcılık içindir (InnoDB ikincil indeksi
-- birincil anahtarı (id) zaten içerir) -> bu sorgular tabloya hiç dönmeden indeksten okunur.
-- Yazma maliyeti: her rezervasyon ekleme ve durum güncellemesi (status sütunu indekste) bir indeks girdisi daha yazar.

ALTER TABLE reservations
    ADD KEY ix_reservations_checkin (check_in, status, unit_id, customer_id);

-- ===== migration kaydı =====
-- Bu dosya içe aktarıldıktan sonra "composer migrate" aynı tabloları yeniden kurmaya çalışmasın diye
-- 001–006 uygulanmış olarak işaretlenir (bin/migrate.php ile aynı tablo).
CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB;
INSERT IGNORE INTO schema_migrations (name, applied_at) VALUES
    ('001_kullanicilar.sql', NOW()),
    ('002_ilanlar.sql', NOW()),
    ('003_rezervasyonlar.sql', NOW()),
    ('004_etkilesim.sql', NOW()),
    ('005_gelismis.sql', NOW()),
    ('006_analiz_indeksleri.sql', NOW());
