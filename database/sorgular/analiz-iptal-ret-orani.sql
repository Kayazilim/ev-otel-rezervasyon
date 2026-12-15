-- Yönetici analizi 3: ilan bazında iptal / ret / süresi dolan sayıları (iptal ve ret oranı için)
-- Uygulamadaki karşılığı: src/Repository/MySql/MySqlAnalyticsRepository.php -> propertyCancellations()
-- (uygulama aynı sorguyu hazırlıklı ifadeyle, ? parametreleriyle çalıştırır)
--
-- Girişi dönemde olan rezervasyonlar sayılır; yalnızca en az @en_az rezervasyonu olan ilanlar gelir
-- (az sayıda rezervasyonla yüzdelerin yanıltmasını önler; uygulamada servis parametresi, varsayılan 3).
-- İptal oranı = iptal / toplam ve ret oranı = ret / toplam iş kuralıdır: AnalyticsService baz puanla hesaplar,
-- oranı en yüksek 10 ilanı seçer (iptal sayısı ve ilan kimliği eşitlik bozucudur). Yüzde SQL'de hesaplanmaz.
--
-- İndeksler (EXPLAIN, ~27 bin rezervasyon): reservations -> ix_reservations_overlap kapsayan indeks taraması (check_in başta değil, tam tablo taraması değil);
-- bookable_units ve properties -> PRIMARY (eq_ref). check_in başlangıçlı indeks ile aralık taraması daraltılabilir (öneri: ix_reservations_checkin).

SET @baslangic = '2026-11-01', @bitis_haric = '2026-12-01', @en_az = 3;

SELECT pr.id AS ilan_id, pr.name AS ilan, COUNT(*) AS toplam,
       SUM(CASE WHEN r.status = 'iptal_edildi' THEN 1 ELSE 0 END) AS iptal,
       SUM(CASE WHEN r.status = 'reddedildi' THEN 1 ELSE 0 END) AS ret,
       SUM(CASE WHEN r.status = 'suresi_doldu' THEN 1 ELSE 0 END) AS suresi_dolan
FROM reservations r
JOIN bookable_units u ON u.id = r.unit_id
JOIN properties pr ON pr.id = u.property_id
WHERE r.check_in >= CAST(@baslangic AS DATE) AND r.check_in < CAST(@bitis_haric AS DATE)
GROUP BY pr.id, pr.name
HAVING COUNT(*) >= @en_az
ORDER BY pr.id;
