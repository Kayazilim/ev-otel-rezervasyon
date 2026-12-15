<?php

declare(strict_types=1);

/*
 * Yerel ayarlar örneği. Kullanmak için bu dosyayı config/yerel.php adıyla kopyalayın ve doldurun:
 *   bash:        cp config/yerel.ornek.php config/yerel.php
 *   PowerShell:  Copy-Item config/yerel.ornek.php config/yerel.php
 * config/yerel.php git'e girmez; parola depoya gönderilmez.
 *
 * ÖNEMLİ: config/app.php sonunda array_replace_recursive ile bu dosyadaki değerleri ortam
 * değişkenlerinin (EVOTEL_DB_* vb.) ÜSTÜNE yazar. Yani buradaki değer, ortam değişkenini geçersiz kılar.
 * Yalnızca değiştirmek istediğiniz anahtarları bırakın. Ders ortamında (WAMP, root, boş parola)
 * bu dosyayı oluşturmanız gerekmez. Veritabanı testleri bu dosyayı okumaz (EVOTEL_TEST_DB_* ile evotel_test);
 * yalnızca SettingsTest, varsa bu dosyayı hesaba katarak ayarları doğrular.
 *
 * Gerçek e-posta (Gmail) için (aşağıdaki yorumlu SMTP bölümünü açın):
 *   1. Google Hesabı → Güvenlik → 2 Adımlı Doğrulama'yı açın.
 *   2. Google Hesabı → "Uygulama şifreleri" bölümünden yeni bir şifre oluşturun (16 karakter).
 *      Buraya Gmail parolanızı değil, bu uygulama şifresini yazın.
 *   3. Deneyin: php bin/eposta-dene.php --kontrol   ve   php bin/eposta-dene.php adiniz@gmail.com
 */

return [
    // Veritabanı bağlantısı (MySQL 8.0 veya üzeri).
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'evotel',
        'user' => 'root',
        // Ders ortamında boş; kendi MySQL parolanız varsa buraya yazın, bu dosya git'e girmez.
        'password' => '',
    ],

    // Veri deposu: 'mysql' (varsayılan) veya 'json' (Aşama 2 deposu). Yorumda bırakın: açılırsa
    // EVOTEL_STORAGE ortam değişkenini geçersiz kılar (README'deki EVOTEL_STORAGE=json yolu çalışmaz).
    // 'storage' => 'mysql',

    // Parola sıfırlama e-postasındaki bağlantının adresi (canlıda gerçek alan adınız; Host başlığı kullanılmaz).
    // YALNIZCA KÖKEN (şema+sunucu+port) yazın, klasör yolu yazmayın (yol otomatik eklenir; yazılırsa atılır).
    // WAMP'ta http://localhost/<klasör>/ ile çalışıyorsanız: 'http://localhost' (varsayılan http://localhost:8000 olduğu için gereklidir).
    // 'app_url' => 'https://evotel.ornek.com',

    // Gerçek e-posta (SMTP) göndermek isterseniz bu bölümün yorumunu kaldırın.
    // Açılmazsa e-postalar gönderilmez, storage/mail klasörüne yazılır (Posta kutusu sayfası).
    // 'mail_driver' => 'smtp',
    // 'mail_from' => 'adiniz@gmail.com',
    // 'smtp' => [
    //     'host' => 'smtp.gmail.com',
    //     'port' => 587,
    //     'secure' => 'tls',
    //     'user' => 'adiniz@gmail.com',
    //     'password' => 'uygulama-sifresi',
    // ],
];
