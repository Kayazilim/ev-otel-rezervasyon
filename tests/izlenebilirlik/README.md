# Test gerekçeleri

`gerekce-*.php` dosyaları, `docs/izlenebilirlik.md` ve `docs/izlenebilirlik-mysql.md` belgelerindeki
"Neden bu testler?" sütununun kaynağıdır. Her dosya şu biçimde bir dizi döndürür:

```php
<?php

declare(strict_types=1);

return [
    'FR-01' => 'Bu kod için hangi testlerin neden seçildiğini anlatan kısa metin.',
];
```

- Anahtar bir SRS kodudur (FR/NFR/BR/AC/UC/CS/T ve MySQL belgesi için VT-01..VT-08); dosyalar ada göre sıralı birleştirilir.
- Metinde `|` ve satır sonu kullanılabilir; üreteç tablo hücresi için kaçışlar.
- Testi olup gerekçesi yazılmamış kodlar üretimde uyarı olarak yazılır ve belgenin sonunda listelenir.
- Bu dosyalar test değildir (adları `*Test.php` ile bitmez, `phpunit.xml` yalnızca `tests/Unit`, `tests/Integration`, `tests/Concurrency` dizinlerini toplar).
- Üretim: `composer izlenebilirlik`, `composer test:mysql:izlenebilirlik`.
