<?php
declare(strict_types=1);

namespace Sp\Core\Support;

use Sp\Core\Database\Database;

/**
 * Panelden yönetilen ayarlar (settings tablosu). Gizli değerler
 * (ödeme anahtarları gibi) uygulama anahtarıyla şifrelenerek saklanır.
 */
final class Settings
{
    /** @var array<string, string>|null */
    private ?array $cache = null;

    public function __construct(private Database $db, private string $appKey = '')
    {
    }

    public function get(string $key, string $default = ''): string
    {
        $all = $this->all();
        return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $v = $this->get($key, $default ? '1' : '0');
        return in_array($v, ['1', 'true', 'on', 'evet'], true);
    }

    public function set(string $key, string $value): void
    {
        if ($this->db->value('SELECT COUNT(*) FROM settings WHERE k = ?', [$key])) {
            $this->db->update('settings', ['v' => $value], ['k' => $key]);
        } else {
            $this->db->insert('settings', ['k' => $key, 'v' => $value]);
        }
        if ($this->cache !== null) {
            $this->cache[$key] = $value;
        }
    }

    public function setSecret(string $key, string $value): void
    {
        $this->set($key, $value === '' ? '' : 'enc:' . Crypto::encrypt($value, $this->appKey));
    }

    public function secret(string $key): string
    {
        $v = $this->get($key);
        if (str_starts_with($v, 'enc:')) {
            return Crypto::decrypt(substr($v, 4), $this->appKey) ?? '';
        }
        return $v;
    }

    /** @return array<string, string> */
    public function all(): array
    {
        if ($this->cache === null) {
            $this->cache = [];
            foreach ($this->db->all('SELECT k, v FROM settings') as $r) {
                $this->cache[(string) $r['k']] = (string) $r['v'];
            }
        }
        return $this->cache;
    }
}
