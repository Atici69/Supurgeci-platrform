<?php
declare(strict_types=1);

namespace Sp\Core\Auth;

use Sp\Core\Database\Database;
use Sp\Core\Http\Session;

/**
 * Yönetici/personel kimlik doğrulama ve rol tabanlı yetki.
 *
 * Tablolar: users, roles, permissions (rol => izin), user_roles.
 * 'admin' rolü her izne sahiptir. İzinler modüllerin manifestinde
 * tanımlanır (ör. "catalog.manage", "orders.view").
 * Müşteri hesapları ayrı tutulur (customers modülü).
 */
final class Auth
{
    /** @var array<string, mixed>|null|false */
    private array|null|false $user = false;
    /** @var array<string, true>|null */
    private ?array $perms = null;

    public function __construct(private Database $db, private Session $session)
    {
    }

    /** @return array<string, mixed>|null */
    public function attempt(string $email, string $password): ?array
    {
        $u = $this->db->first('SELECT * FROM users WHERE email = ? AND active = 1', [mb_strtolower(trim($email))]);
        // Kullanıcı yoksa da hash doğrulaması yapılır (zamanlama farkı olmasın)
        $hash = $u['password'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if (!password_verify($password, (string) $hash) || !$u) {
            return null;
        }
        if (password_needs_rehash((string) $u['password'], PASSWORD_DEFAULT)) {
            $this->db->update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $u['id']]);
        }
        $this->login($u);
        return $u;
    }

    /** @param array<string, mixed> $user */
    public function login(array $user): void
    {
        $this->session->regenerate();
        $this->session->set('uid', (int) $user['id']);
        $this->db->update('users', ['last_login_at' => $this->db->now()], ['id' => $user['id']]);
        $this->user = false;
        $this->perms = null;
    }

    public function logout(): void
    {
        $this->session->forget('uid');
        $this->session->regenerate();
        $this->user = null;
        $this->perms = null;
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->user === false) {
            $id = (int) $this->session->get('uid', 0);
            $this->user = $id ? $this->db->first('SELECT * FROM users WHERE id = ? AND active = 1', [$id]) : null;
        }
        return $this->user;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function id(): int
    {
        return (int) ($this->user()['id'] ?? 0);
    }

    public function can(string $permission): bool
    {
        $u = $this->user();
        if (!$u) {
            return false;
        }
        if ($this->perms === null) {
            $this->perms = [];
            $rows = $this->db->all('SELECT r.slug, p.permission FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                LEFT JOIN role_permissions p ON p.role_id = r.id WHERE ur.user_id = ?', [$u['id']]);
            foreach ($rows as $r) {
                if ($r['slug'] === 'admin') {
                    $this->perms['*'] = true;
                }
                if ($r['permission']) {
                    $this->perms[(string) $r['permission']] = true;
                }
            }
        }
        if (isset($this->perms['*']) || isset($this->perms[$permission])) {
            return true;
        }
        // "catalog.*" gibi joker izin
        $ns = strstr($permission, '.', true);
        return $ns !== false && isset($this->perms[$ns . '.*']);
    }

    /** @param list<string> $roles rol kısa adları */
    public function createUser(string $email, string $password, string $name, array $roles = ['admin']): int
    {
        if (mb_strlen($password) < 10) {
            throw new \InvalidArgumentException('Şifre en az 10 karakter olmalı.');
        }
        $id = $this->db->insert('users', [
            'email' => mb_strtolower(trim($email)),
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'name' => $name,
            'active' => 1,
            'created_at' => $this->db->now(),
            'updated_at' => $this->db->now(),
        ]);
        foreach ($roles as $slug) {
            $rid = (int) $this->db->value('SELECT id FROM roles WHERE slug = ?', [$slug]);
            if ($rid) {
                $this->db->insert('user_roles', ['user_id' => $id, 'role_id' => $rid]);
            }
        }
        return $id;
    }
}
