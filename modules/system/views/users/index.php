<?php /** @var array $users */ ?>
<div class="toolbar"><a class="btn btn-primary" href="<?= e(url('/yonetim/kullanicilar/yeni')) ?>">Yeni kullanıcı</a><a class="btn" href="<?= e(url('/yonetim/kullanicilar/roller')) ?>">Roller ve izinler</a></div>
<section class="card"><table class="table">
    <thead><tr><th>Ad</th><th>E-posta</th><th>Roller</th><th>Son giriş</th><th>Durum</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr><td><?= e($u['name']) ?></td><td><?= e($u['email']) ?></td><td><?= e($u['roles'] ?: '—') ?></td><td><?= e(ago($u['last_login_at'])) ?></td>
            <td><span class="badge badge-<?= $u['active'] ? 'ok' : 'muted' ?>"><?= $u['active'] ? 'Aktif' : 'Pasif' ?></span></td>
            <td class="right"><a href="<?= e(url('/yonetim/kullanicilar/' . $u['id'])) ?>">Düzenle</a></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></section>
