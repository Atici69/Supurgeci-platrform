<?php
/**
 * Süpürgeci Platform yapılandırması.
 * Kurulum sihirbazı bu dosyayı config/config.php olarak oluşturur.
 * config.php depoya GİRMEZ (.gitignore). Gizli değerler ortam
 * değişkeniyle de verilebilir: SP_DB_PASS, SP_APP_KEY.
 */
return [
    'app' => [
        'url' => 'https://www.supurgeci.com.tr',   // sonunda / olmadan
        'key' => 'BURAYA-64-KARAKTERLIK-RASTGELE-ANAHTAR',  // ayar şifreleme anahtarı; değiştirilirse şifreli ayarlar okunamaz
        'debug' => false,
        'env' => 'production',                     // production | staging | development
    ],
    'db' => [
        'driver' => 'mysql',
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'kullanici_supurgeci',
        'user' => 'kullanici_supurgeci',
        'pass' => '',
    ],
    'mail' => [
        'from' => 'siparis@supurgeci.com.tr',
        'from_name' => 'Süpürgeci',
        'smtp_host' => '',
        'smtp_port' => 587,
        'smtp_user' => '',
        'smtp_pass' => '',
    ],
];
