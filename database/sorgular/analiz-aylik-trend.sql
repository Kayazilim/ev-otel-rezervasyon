-- Yönetici analizi 2: aylık trend, son 12 ay (LAG pencere fonksiyonu)
-- Uygulamadaki karşılığı: src/Repository/MySql/MySqlAnalyticsRepository.php -> monthlyTrend()
-- (uygulama aynı sorguyu hazırlıklı ifadeyle, ? parametreleriyle çalıştırır; MySQL 8 gerekir)
--
-- @ilk_ay: pencerenin ilk ayı (ayın 1'i değilse uygulama ayın 1'ine çeker; @ay_sayisi < 1 ise uygulama sorguyu çalıştırmaz, boş döner); @ay_sayisi: kaç ay (uygulamada 12, seçilen dönemin bitiş ayında biter).
-- Sütunlar: ay, rezervasyon sayısı (girişi o ayda), net gelir (BR-30 tanımı), önceki ayın net geliri.
--   onceki_net_gelir = LAG(net_gelir) OVER (ORDER BY ay): ilk ayda NULL.
-- Önceki aya göre değişim yüzdesi iş kuralıdır, uygulamada AnalyticsService hesaplar
-- ((net - önceki) / önceki; önceki NULL veya 0 ise tanımsız).
-- Rezervasyonsuz aylar da satır olarak gelir (özyinelemeli ay listesi + LEFT JOIN).
--
-- İndeksler (EXPLAIN, ~27 bin rezervasyon): reservations -> ix_reservations_overlap kapsayan indeks taraması (check_in ile başlayan indeks yok,
-- tarih aralığı birim önekini kullanamaz; veri büyürse ix_reservations_checkin (check_in, status, unit_id, customer_id) önerilir); payments -> ix_payments_reservation.

SET @ilk_ay = '2025-12-01', @ay_sayisi = 12;

WITH RECURSIVE aylar (ay, sira) AS (
    SELECT CAST(@ilk_ay AS DATE), 1
    UNION ALL
    SELECT DATE_ADD(ay, INTERVAL 1 MONTH), sira + 1 FROM aylar WHERE sira < @ay_sayisi
),
aylik AS (
    SELECT a.ay, COUNT(r.id) AS rezervasyon, COALESCE(SUM(o.odenen - o.iade), 0) AS net_gelir
    FROM aylar a
    LEFT JOIN reservations r ON r.check_in >= a.ay AND r.check_in < DATE_ADD(a.ay, INTERVAL 1 MONTH)
    LEFT JOIN (
        SELECT reservation_id,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN amount ELSE 0 END) AS odenen,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN refund_amount ELSE 0 END) AS iade
        FROM payments
        GROUP BY reservation_id
    ) o ON o.reservation_id = r.id
    GROUP BY a.ay
)
SELECT ay, rezervasyon, net_gelir, LAG(net_gelir) OVER (ORDER BY ay) AS onceki_net_gelir
FROM aylik
ORDER BY ay;
