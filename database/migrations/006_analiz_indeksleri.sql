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
