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
