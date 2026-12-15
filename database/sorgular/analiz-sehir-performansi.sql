-- Yönetici analizi 1: şehir bazlı performans (RANK pencere fonksiyonu)
-- Uygulamadaki karşılığı: src/Repository/MySql/MySqlAnalyticsRepository.php -> cityPerformance()
-- (uygulama aynı sorguyu hazırlıklı ifadeyle, ? parametreleriyle çalıştırır; MySQL 8 gerekir)
--
-- Sütunlar: şehir, ilan sayısı (aktif/pasif), satılan gece, net gelir ve gelir sırası.
--   Satılan gece = Onaylandı + Tamamlandı rezervasyonların dönemle kesişen geceleri (BR-30 "dolu gece")
--   Net gelir    = girişi dönemde olan rezervasyonların tahsil edilen ödemeleri - iadeler (BR-30)
--   Sıra         = RANK() OVER (ORDER BY net_gelir DESC): eşit gelir aynı sırayı alır (1, 2, 2, 4)
-- Şehirler büyük/küçük harf ve aksan duyarlı (ikili) gruplanır: 'izmir' ile 'İzmir' ayrı satırdır (JSON deposuyla aynı).
-- Tüm ilan durumları gelire katılır (ReportService ile tutarlı: şehir net gelirleri toplamı = rapor toplam net geliri). Dönem yarı açıktır: [@baslangic, @bitis_haric).
--
-- İndeksler (EXPLAIN, ~27 bin rezervasyon, tam tablo taraması YOK): properties -> ix_properties_status_city (kapsayan indeks);
-- bookable_units -> uq_units_property_name (kapsayan); reservations -> ix_reservations_overlap (unit_id önekiyle, ref); payments -> ix_payments_reservation (ödeme özeti bir kez, indeks taraması).

SET @baslangic = '2026-11-01', @bitis_haric = '2026-12-01';

WITH sehir AS (
    SELECT MIN(pr.city) AS sehir,
           COUNT(DISTINCT CASE WHEN pr.status IN ('aktif', 'pasif') THEN pr.id END) AS ilan_sayisi,
           COALESCE(SUM(CASE WHEN r.status IN ('onaylandi', 'tamamlandi')
                             THEN DATEDIFF(LEAST(r.check_out, CAST(@bitis_haric AS DATE)), GREATEST(r.check_in, CAST(@baslangic AS DATE))) END), 0) AS satilan_gece,
           COALESCE(SUM(CASE WHEN r.check_in >= CAST(@baslangic AS DATE) AND r.check_in < CAST(@bitis_haric AS DATE)
                             THEN o.odenen - o.iade END), 0) AS net_gelir
    FROM properties pr
    LEFT JOIN bookable_units u ON u.property_id = pr.id
    LEFT JOIN reservations r ON r.unit_id = u.id AND r.check_in < CAST(@bitis_haric AS DATE) AND r.check_out > CAST(@baslangic AS DATE)
    LEFT JOIN (
        SELECT reservation_id,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN amount ELSE 0 END) AS odenen,
               SUM(CASE WHEN status IN ('basarili', 'kismen_iade', 'iade_edildi') THEN refund_amount ELSE 0 END) AS iade
        FROM payments
        GROUP BY reservation_id
    ) o ON o.reservation_id = r.id
    GROUP BY pr.city COLLATE utf8mb4_bin
)
SELECT sehir, ilan_sayisi, satilan_gece, net_gelir,
       RANK() OVER (ORDER BY net_gelir DESC) AS gelir_sirasi
FROM sehir
ORDER BY gelir_sirasi, sehir;
