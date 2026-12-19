<?php /** @var array $flash @var string $back */ ?><!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Giriş · <?= e(setting('site.name', 'Süpürgeci')) ?> Yönetim</title>
<link rel="stylesheet" href="<?= e(asset('modules/system/assets/admin.css')) ?>"></head>
<body class="adm-login">
<form class="login-card" method="post" action="<?= e(url('/yonetim/giris')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="donus" value="<?= e($back) ?>">
    <div class="adm-brand"><span class="adm-logo">S</span><span><?= e(setting('site.name', 'Süpürgeci')) ?><small>Yönetim paneli</small></span></div>
    <?php foreach ($flash as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
    <label>E-posta<input type="email" name="email" autocomplete="username" required autofocus></label>
    <label>Şifre<input type="password" name="password" autocomplete="current-password" required></label>
    <button class="btn btn-primary btn-block" type="submit">Giriş yap</button>
</form>
</body></html>
