<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;

final class UsersController extends AdminController
{
    public function index(Request $r): Response
    {
        $users = $this->app->db()->all('SELECT * FROM users ORDER BY id');
        $map = [];
        foreach ($this->app->db()->all('SELECT ur.user_id, r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id') as $row) {
            $map[(int) $row['user_id']][] = $row['name'];
        }
        foreach ($users as &$u) {
            $u['roles'] = implode(', ', $map[(int) $u['id']] ?? []);
        }
        unset($u);
        return $this->page('system::users/index', 'Kullanıcılar', ['users' => $users]);
    }

    public function create(Request $r): Response
    {
        return $this->page('system::users/form', 'Yeni kullanıcı', ['u' => null, 'roles' => $this->roleList(), 'userRoles' => []]);
    }

    public function store(Request $r): Response
    {
        $errors = $this->validate($r, ['name' => 'required|max:120', 'email' => 'required|email', 'password' => 'required|min:10'],
            ['name' => 'Ad', 'email' => 'E-posta', 'password' => 'Şifre']);
        if (!$errors && $this->app->db()->value('SELECT id FROM users WHERE email = ?', [mb_strtolower($r->str('email'))])) {
            $errors['email'] = 'Bu e-posta ile bir kullanıcı var.';
        }
        if ($errors) {
            return $this->redirect('/yonetim/kullanicilar/yeni', implode(' ', $errors), 'error');
        }
        $roleSlugs = array_column($this->app->db()->all('SELECT slug FROM roles WHERE id IN (' . $this->idList((array) $r->input('roles', [])) . ')'), 'slug');
        $id = $this->app->auth()->createUser($r->str('email'), (string) $r->post['password'], $r->str('name'), $roleSlugs);
        Activity::log('user.create', 'user', $id, ['email' => $r->str('email'), 'roles' => $roleSlugs]);
        return $this->redirect('/yonetim/kullanicilar', 'Kullanıcı oluşturuldu.');
    }

    public function edit(Request $r): Response
    {
        $u = $this->app->db()->first('SELECT * FROM users WHERE id = ?', [(int) $r->param('id')]);
        if (!$u) {
            return $this->redirect('/yonetim/kullanicilar', 'Kullanıcı bulunamadı.', 'error');
        }
        $userRoles = array_map('intval', array_column($this->app->db()->all('SELECT role_id FROM user_roles WHERE user_id = ?', [$u['id']]), 'role_id'));
        return $this->page('system::users/form', $u['name'], ['u' => $u, 'roles' => $this->roleList(), 'userRoles' => $userRoles]);
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $db = $this->app->db();
        $data = ['name' => $r->str('name'), 'active' => $r->input('active') ? 1 : 0, 'updated_at' => $db->now()];
        if ($id === $this->app->auth()->id()) {
            $data['active'] = 1;   // kendi hesabını kapatamaz
        }
        $pass = (string) ($r->post['password'] ?? '');
        if ($pass !== '') {
            if (mb_strlen($pass) < 10) {
                return $this->redirect("/yonetim/kullanicilar/$id", 'Şifre en az 10 karakter olmalı.', 'error');
            }
            $data['password'] = password_hash($pass, PASSWORD_DEFAULT);
        }
        $roleIds = array_map('intval', (array) $r->input('roles', []));
        $adminRole = (int) $db->value("SELECT id FROM roles WHERE slug = 'admin'");
        $otherAdmins = (int) $db->value('SELECT COUNT(*) FROM user_roles ur JOIN users u ON u.id = ur.user_id WHERE ur.role_id = ? AND u.active = 1 AND u.id != ?', [$adminRole, $id]);
        if (!in_array($adminRole, $roleIds, true) && $otherAdmins === 0) {
            return $this->redirect("/yonetim/kullanicilar/$id", 'En az bir aktif yönetici kalmalı.', 'error');
        }
        $db->transaction(function () use ($db, $id, $data, $roleIds) {
            $db->update('users', $data, ['id' => $id]);
            $db->delete('user_roles', ['user_id' => $id]);
            foreach ($roleIds as $rid) {
                $db->insert('user_roles', ['user_id' => $id, 'role_id' => $rid]);
            }
        });
        Activity::log('user.update', 'user', $id, ['roles' => $roleIds, 'password_changed' => $pass !== '']);
        return $this->redirect('/yonetim/kullanicilar', 'Kullanıcı güncellendi.');
    }

    public function rolesPage(Request $r): Response
    {
        $perms = $this->app->db()->all('SELECT * FROM permissions ORDER BY module, slug');
        $grants = [];
        foreach ($this->app->db()->all('SELECT role_id, permission FROM role_permissions') as $g) {
            $grants[(int) $g['role_id']][$g['permission']] = true;
        }
        return $this->page('system::users/roles', 'Roller ve izinler', ['roles' => $this->roleList(), 'perms' => $perms, 'grants' => $grants]);
    }

    public function saveRoles(Request $r): Response
    {
        $db = $this->app->db();
        $valid = array_column($db->all('SELECT slug FROM permissions'), 'slug');
        $input = (array) $r->input('grant', []);
        $db->transaction(function () use ($db, $valid, $input) {
            foreach ($this->roleList() as $role) {
                if ($role['slug'] === 'admin') {
                    continue;   // yönetici her zaman tüm izinlere sahip
                }
                $db->delete('role_permissions', ['role_id' => $role['id']]);
                foreach ((array) ($input[$role['id']] ?? []) as $perm => $on) {
                    if (in_array($perm, $valid, true)) {
                        $db->insert('role_permissions', ['role_id' => $role['id'], 'permission' => $perm]);
                    }
                }
            }
        });
        Activity::log('roles.update', 'role');
        return $this->redirect('/yonetim/kullanicilar/roller', 'İzinler kaydedildi.');
    }

    /** @return list<array<string, mixed>> */
    private function roleList(): array
    {
        return $this->app->db()->all('SELECT * FROM roles ORDER BY id');
    }

    /** @param array<int|string, mixed> $ids */
    private function idList(array $ids): string
    {
        $ids = array_filter(array_map('intval', $ids));
        return $ids ? implode(',', $ids) : '0';
    }
}
