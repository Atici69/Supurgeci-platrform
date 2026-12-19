<?php
declare(strict_types=1);

namespace Sp\Core\Support;

/** AES-256-GCM (OpenSSL) ile şifreleme; anahtar config app.key'den türetilir. */
final class Crypto
{
    public static function encrypt(string $plain, string $key): string
    {
        $k = hash('sha256', $key, true);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = (string) openssl_encrypt($plain, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $encoded, string $key): ?string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $k = hash('sha256', $key, true);
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    public static function randomKey(): string
    {
        return bin2hex(random_bytes(32));
    }
}
