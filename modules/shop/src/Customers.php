<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;

/** Mağaza müşterileri (yönetim kullanıcılarından ayrı). */
final class Customers
{
    private ?array $current = null;
    private bool $loaded = false;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, mixed>|null */
    public function current(): ?array
    {
        if (!$this->loaded) {
            $this->loaded = true;
            $id = (int) $this->app->session()->get('shop.customer');
            $this->current = $id ? $this->app->db()->first('SELECT * FROM customers WHERE id = ? AND active = 1', [$id]) : null;
            if ($id && !$this->current) {
                $this->app->session()->forget('shop.customer');
            }
        }
        return $this->current;
    }

    /** Bellekteki müşteriyi unut (uygulama API'si her istekte kimliği yeniden okur). */
    public function reset(): void
    {
        $this->current = null;
        $this->loaded = false;
    }

    public function id(): int
    {
        return (int) ($this->current()['id'] ?? 0);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->app->db()->first('SELECT * FROM customers WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->app->db()->first('SELECT * FROM customers WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    /**
     * @param array<string, mixed> $data email, password, first_name, last_name, phone, marketing_consent
     * @return int|string yeni müşteri kimliği ya da hata mesajı
     */
    public function register(array $data): int|string
    {
        $email = mb_strtolower(trim((string) $data['email']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Geçerli bir e-posta adresi yazın.';
        }
        if (mb_strlen((string) $data['password']) < 8) {
            return 'Şifre en az 8 karakter olmalı.';
        }
        if (trim((string) $data['first_name']) === '' || trim((string) $data['last_name']) === '') {
            return 'Ad ve soyad gerekli.';
        }
        if ($this->findByEmail($email)) {
            return 'Bu e-posta ile kayıtlı bir hesap var. Giriş yapabilir ya da şifrenizi yenileyebilirsiniz.';
        }
        $db = $this->app->db();
        $id = $db->insert('customers', [
            'email' => $email, 'password_hash' => password_hash((string) $data['password'], PASSWORD_DEFAULT),
            'first_name' => mb_substr(trim((string) $data['first_name']), 0, 80), 'last_name' => mb_substr(trim((string) $data['last_name']), 0, 80),
            'phone' => mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($data['phone'] ?? '')), 0, 30),
            'marketing_consent' => (!empty($data['marketing_consent']) || !empty($data['consent_email']) || !empty($data['consent_sms'])) ? 1 : 0, 'points' => 0, 'active' => 1, 'reset_token_hash' => '',
            'created_at' => $db->now(), 'updated_at' => $db->now(),
        ]);
        // aynı e-postayla verilmiş misafir siparişleri hesaba bağla
        $db->query('UPDATE orders SET customer_id = ? WHERE customer_id = 0 AND email = ?', [$id, $email]);
        $this->app->events()->dispatch('customer.registered', ['id' => $id, 'email' => $email]);
        return $id;
    }

    /** @return array<string, mixed>|null */
    public function attempt(string $email, string $password): ?array
    {
        $c = $this->findByEmail($email);
        if (!$c || !$c['active'] || $c['password_hash'] === '' || !password_verify($password, $c['password_hash'])) {
            return null;
        }
        if (password_needs_rehash($c['password_hash'], PASSWORD_DEFAULT)) {
            $this->app->db()->update('customers', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $c['id']]);
        }
        return $c;
    }

    /** @param array<string, mixed> $c */
    public function login(array $c): void
    {
        $this->app->session()->regenerate();
        $this->app->session()->set('shop.customer', (int) $c['id']);
        $this->app->db()->update('customers', ['last_login_at' => $this->app->db()->now()], ['id' => $c['id']]);
        $this->current = null;
        $this->loaded = false;
        $this->app->container->get('cart')->attachCustomer((int) $c['id']);
    }

    public function logout(): void
    {
        $this->app->session()->forget('shop.customer');
        $this->app->session()->forget('shop.cart');
        $this->app->session()->regenerate();
        $this->current = null;
        $this->loaded = true;
    }

    /** Şifre yenileme bağlantısı gönder (hesap yoksa da aynı yanıt verilir). */
    public function sendReset(string $email): void
    {
        $c = $this->findByEmail($email);
        if (!$c || !$c['active']) {
            return;
        }
        $token = bin2hex(random_bytes(24));
        $this->app->db()->update('customers', ['reset_token_hash' => hash('sha256', $token), 'reset_expires_at' => date('Y-m-d H:i:s', time() + 3600)], ['id' => $c['id']]);
        $this->app->container->get('shop.mail')->send($c['email'], 'Şifre yenileme', 'password-reset', ['c' => $c, 'link' => url('/hesabim/sifre-yenile/' . $token)]);
    }

    /** @return array<string, mixed>|null */
    public function findByResetToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $c = $this->app->db()->first('SELECT * FROM customers WHERE reset_token_hash = ?', [hash('sha256', $token)]);
        return $c && $c['reset_expires_at'] && strtotime((string) $c['reset_expires_at']) > time() ? $c : null;
    }

    public function setPassword(int $id, string $password): void
    {
        $this->app->db()->update('customers', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'reset_token_hash' => '', 'reset_expires_at' => null,
            'updated_at' => $this->app->db()->now()], ['id' => $id]);
    }

    /** Puan hareketi (eksi: harcama). Bakiye eksiye düşmez. */
    public function addPoints(int $customerId, int $delta, string $note, int $orderId = 0): void
    {
        if (!$customerId || !$delta) {
            return;
        }
        $db = $this->app->db();
        $db->insert('customer_points', ['customer_id' => $customerId, 'order_id' => $orderId, 'delta' => $delta, 'note' => mb_substr($note, 0, 190), 'created_at' => $db->now()]);
        $db->query('UPDATE customers SET points = CASE WHEN points + ? < 0 THEN 0 ELSE points + ? END WHERE id = ?', [$delta, $delta, $customerId]);
        if ($this->current && (int) $this->current['id'] === $customerId) {
            $this->loaded = false;
        }
    }

    /** @return list<array<string, mixed>> */
    public function addresses(int $customerId): array
    {
        return $this->app->db()->all('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC', [$customerId]);
    }

    /** @param array<string, mixed> $a */
    public function saveAddress(int $customerId, array $a, int $id = 0): int
    {
        $db = $this->app->db();
        $row = Address::clean($a) + ['customer_id' => $customerId, 'title' => mb_substr(trim((string) ($a['title'] ?? '')) ?: 'Adresim', 0, 60),
            'is_default' => !empty($a['is_default']) ? 1 : 0, 'updated_at' => $db->now()];
        if ($row['is_default']) {
            $db->query('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?', [$customerId]);
        }
        if ($id && $db->value('SELECT id FROM customer_addresses WHERE id = ? AND customer_id = ?', [$id, $customerId])) {
            $db->update('customer_addresses', $row, ['id' => $id]);
        } else {
            $row['created_at'] = $db->now();
            if (!$db->value('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?', [$customerId])) {
                $row['is_default'] = 1;
            }
            $id = $db->insert('customer_addresses', $row);
        }
        return $id;
    }

    public function toggleFavorite(int $customerId, int $productId): bool
    {
        $db = $this->app->db();
        if ($db->value('SELECT id FROM favorites WHERE customer_id = ? AND product_id = ?', [$customerId, $productId])) {
            $db->delete('favorites', ['customer_id' => $customerId, 'product_id' => $productId]);
            $this->app->events()->dispatch('favorite.toggled', ['customer_id' => $customerId, 'product_id' => $productId, 'on' => false]);
            return false;
        }
        $db->insert('favorites', ['customer_id' => $customerId, 'product_id' => $productId, 'created_at' => $db->now()]);
        $this->app->events()->dispatch('favorite.toggled', ['customer_id' => $customerId, 'product_id' => $productId, 'on' => true]);
        return true;
    }
}
