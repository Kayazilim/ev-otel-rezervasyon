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
-- İndeksler: reservations -> tek check_in aralık taraması (12 ayrı aralık kontrolü yok); ix_reservations_checkin (check_in, ...) aralığı
-- kullanır, gruplama DATE_FORMAT ile ay başına yapılır, sonra özyinelemeli ay listesi LEFT JOIN edilir; payments -> ix_payments_reservation.

SET @ilk_ay = '2025-12-01', @ay_sayisi = 12;

WITH RECURSIVE donem_ozet AS (
    SELECT CAST(DATE_FORMAT(r.check_in, '%Y-%m-01') AS DATE) AS ay,
           COUNT(r.id) AS rezervasyon,
           COALESCE(SUM(o.odenen - o.iade), 0) AS net_gelir
    FROM reservations r
    LEFT JOIN (
        SELECT reservation_id,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN amount ELSE 0 END) AS odenen,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN refund_amount ELSE 0 END) AS iade
        FROM payments
        GROUP BY reservation_id
    ) o ON o.reservation_id = r.id
    WHERE r.check_in >= CAST(@ilk_ay AS DATE)
      AND r.check_in < DATE_ADD(CAST(@ilk_ay AS DATE), INTERVAL @ay_sayisi MONTH)
    GROUP BY CAST(DATE_FORMAT(r.check_in, '%Y-%m-01') AS DATE)
),
aylar (ay, sira) AS (
    SELECT CAST(@ilk_ay AS DATE), 1
    UNION ALL
    SELECT DATE_ADD(ay, INTERVAL 1 MONTH), sira + 1 FROM aylar WHERE sira < @ay_sayisi
),
aylik AS (
    SELECT a.ay, COALESCE(d.rezervasyon, 0) AS rezervasyon, COALESCE(d.net_gelir, 0) AS net_gelir
    FROM aylar a
    LEFT JOIN donem_ozet d ON d.ay = a.ay
)
SELECT ay, rezervasyon, net_gelir, LAG(net_gelir) OVER (ORDER BY ay) AS onceki_net_gelir
FROM aylik
ORDER BY ay;
