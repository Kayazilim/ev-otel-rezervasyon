# Örnek veri parçaları (phpMyAdmin için)

`database/ornek-veri.sql` yaklaşık 32 MB'tır; WAMP phpMyAdmin'in varsayılan yükleme sınırı (`upload_max_filesize` 2 MB) ve
`max_execution_time` sınırına takılır. Bu klasördeki `ornek-veri-NN.sql` dosyaları aynı verinin her biri 1,9 MB'ı aşmayan
parçalarıdır. Her parça kendi oturum başlığını (`USE evotel`, `SET NAMES utf8mb4`, `FOREIGN_KEY_CHECKS=0` ...) ve kapanışını içerir.

## Adımlar

1. phpMyAdmin → **İçe Aktar** ile önce `database/schema.sql` dosyasını yükleyin (`evotel` veritabanı oluşur).
2. Sırayla `ornek-veri-01.sql`, `ornek-veri-02.sql`, ... son parçaya kadar **her birini ayrı ayrı** yükleyin. Sıra önemlidir
   (parçalar INSERT sınırından kesilir; bir tablonun satırları iki parçaya düşebilir).
3. Bir parça "zaman aşımı" verirse aynı parçayı yeniden yüklemeyin; kısmen yüklenmiş olabilir. Önce `schema.sql`'i yeniden
   yükleyip baştan başlayın.

Komut satırı: `mysql -u root < database/schema.sql` sonra `for f in database/ornek-veri-parcalar/ornek-veri-*.sql; do mysql -u root < "$f"; done`.

## Yeniden üretme

`database/ornek-veri.sql` değişirse: `composer ornek-veri:bol` (`php bin/ornek-veri-bol.php [--boyut=1900000]`).
