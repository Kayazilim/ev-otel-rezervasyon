-- Yönetici analizi 4: müşteri segmenti, en çok harcayan 10 müşteri (NTILE pencere fonksiyonu)
-- Uygulamadaki karşılığı: src/Repository/MySql/MySqlAnalyticsRepository.php -> customerSegments()
-- (uygulama aynı sorguyu hazırlıklı ifadeyle, ? parametreleriyle çalıştırır; MySQL 8 gerekir)
--
-- Dönemde girişi olan rezervasyonlar müşteriye göre toplanır. Harcama = tahsil edilen ödemeler - iadeler (BR-30).
-- ceyrek = NTILE(4) OVER (ORDER BY harcama DESC, musteri_id): dönemde rezervasyonu olan TÜM müşteriler
-- harcamaya göre dörde bölünür (1 = en çok harcayan çeyrek); çıktı yalnızca ilk 10 müşteridir.
-- E-posta bilinçli olarak seçilmez (kişisel veri); ilk/son giriş günleri giriş tarihleridir.
--
-- İndeksler (EXPLAIN, ~27 bin rezervasyon): reservations -> TAM TABLO TARAMASI (type=ALL; customer_id indeksi tarih aralığına yaramaz).
-- Öneri: ix_reservations_checkin (check_in, status, unit_id, customer_id) planı range + kapsayan indekse çevirir. users -> PRIMARY (eq_ref); payments -> ix_payments_reservation.

SET @baslangic = '2026-11-01', @bitis_haric = '2026-12-01';

WITH musteri AS (
    SELECT c.id AS musteri_id, CONCAT(c.first_name, ' ', c.last_name) AS ad_soyad,
           COUNT(*) AS rezervasyon,
           SUM(CASE WHEN r.status = 'tamamlandi' THEN 1 ELSE 0 END) AS tamamlanan,
           COALESCE(SUM(o.odenen - o.iade), 0) AS harcama,
           MIN(r.check_in) AS ilk_giris, MAX(r.check_in) AS son_giris
    FROM reservations r
    JOIN users c ON c.id = r.customer_id
    LEFT JOIN (
        SELECT reservation_id,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN amount ELSE 0 END) AS odenen,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN refund_amount ELSE 0 END) AS iade
        FROM payments
        GROUP BY reservation_id
    ) o ON o.reservation_id = r.id
    WHERE r.check_in >= CAST(@baslangic AS DATE) AND r.check_in < CAST(@bitis_haric AS DATE)
    GROUP BY c.id, c.first_name, c.last_name
)
SELECT musteri_id, ad_soyad, rezervasyon, tamamlanan, harcama, ilk_giris, son_giris,
       NTILE(4) OVER (ORDER BY harcama DESC, musteri_id) AS ceyrek
FROM musteri
ORDER BY harcama DESC, musteri_id
LIMIT 10;
