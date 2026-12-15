-- EvOtel birleşik şema (ders teslimi için tek dosya kopya).
-- Asıl kaynak database/migrations/001-004 dosyalarıdır; bu dosya onların sırayla birleştirilmiş halidir.
-- bin/migrate.php ile kurulumda KULLANILMAZ. phpMyAdmin "İçe aktar" veya `mysql < schema.sql` ile tek başına çalışır.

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


-- ===== migration kaydı =====
-- Bu dosya içe aktarıldıktan sonra "composer migrate" aynı tabloları yeniden kurmaya çalışmasın diye
-- 001–004 uygulanmış olarak işaretlenir (bin/migrate.php ile aynı tablo).
CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB;
INSERT IGNORE INTO schema_migrations (name, applied_at) VALUES
    ('001_kullanicilar.sql', NOW()),
    ('002_ilanlar.sql', NOW()),
    ('003_rezervasyonlar.sql', NOW()),
    ('004_etkilesim.sql', NOW());
