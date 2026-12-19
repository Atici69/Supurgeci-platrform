<?php
/**
 * Web kurulum sihirbazı. Yalnızca config/config.php yokken çalışır;
 * kurulum bitince kendini kapatır (config oluşur).
 */
declare(strict_types=1);

use Sp\Core\App;
use Sp\Core\Config;
use Sp\Core\Install\Installer;

session_name('sp_install');
session_start();
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(16));
}
$errors = [];
$done = false;
$req = Installer::requirements();
$reqOk = !in_array(false, array_column($req, 1), true);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$guessUrl = $scheme . '://' . preg_replace('/[^a-z0-9.:-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'))
    . rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$in = fn(string $k, string $d = '') => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : $d;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals($_SESSION['install_csrf'], (string) ($_POST['_csrf'] ?? ''))) {
        $errors[] = 'Form süresi doldu, sayfayı yenileyin.';
    }
    $data = [
        'url' => $in('url', $guessUrl), 'db_host' => $in('db_host', 'localhost'), 'db_name' => $in('db_name'),
        'db_user' => $in('db_user'), 'db_pass' => (string) ($_POST['db_pass'] ?? ''), 'site_name' => $in('site_name', 'Süpürgeci'),
        'mail_from' => $in('admin_email'),
    ];
    if (!filter_var($data['url'], FILTER_VALIDATE_URL)) $errors[] = 'Site adresi geçersiz.';
    if (!filter_var($in('admin_email'), FILTER_VALIDATE_EMAIL)) $errors[] = 'Yönetici e-postası geçersiz.';
    if (mb_strlen((string) ($_POST['admin_pass'] ?? '')) < 10) $errors[] = 'Yönetici şifresi en az 10 karakter olmalı.';
    if (!$reqOk) $errors[] = 'Sunucu gereksinimleri karşılanmıyor.';
    $config = Installer::buildConfig($data);
    if (!$errors && ($err = Installer::testDatabase($config['db']))) $errors[] = $err;
    if (!$errors) {
        try {
            $app = new App(new Config($config));
            Installer::install($app, $in('admin_email'), (string) $_POST['admin_pass'], $in('admin_name', 'Yönetici'), $data['site_name']);
            Installer::writeConfig($config, SP_ROOT . '/config/config.php');
            $done = true;
        } catch (Throwable $e) {
            $errors[] = 'Kurulum hatası: ' . $e->getMessage();
        }
    }
}
?><!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Süpürgeci Kurulum</title>
<style>
body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f4f7fb;color:#0f172a;margin:0;padding:32px 16px}
.box{max-width:640px;margin:0 auto;background:#fff;border-radius:16px;box-shadow:0 10px 30px rgba(15,23,42,.08);padding:32px}
h1{margin:0 0 4px;font-size:24px;color:#0b5fff}p.lead{margin:0 0 24px;color:#475569}
fieldset{border:1px solid #e2e8f0;border-radius:12px;padding:16px;margin:0 0 16px}legend{font-weight:600;padding:0 6px}
label{display:block;font-size:14px;margin:10px 0 4px}input{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:15px}
button{background:#0b5fff;color:#fff;border:0;border-radius:10px;padding:12px 20px;font-size:16px;font-weight:600;cursor:pointer;width:100%}
.err{background:#fef2f2;color:#991b1b;border-radius:10px;padding:10px 14px;margin-bottom:12px}.ok{background:#ecfdf5;color:#065f46;border-radius:10px;padding:14px}
table{width:100%;font-size:14px;border-collapse:collapse}td{padding:4px 0;border-bottom:1px solid #f1f5f9}.y{color:#059669}.n{color:#dc2626}
</style></head><body><div class="box">
<h1>Süpürgeci Platform</h1><p class="lead">Kurulum sihirbazı · sürüm <?= e(SP_VERSION) ?></p>
<?php if ($done): ?>
  <div class="ok"><strong>Kurulum tamamlandı.</strong><br>Yönetim paneli: <a href="<?= e(rtrim($data['url'], '/')) ?>/yonetim"><?= e(rtrim($data['url'], '/')) ?>/yonetim</a><br>
  Zamanlanmış görev için cPanel › Cron Jobs'a her 5 dakikada bir <code>php <?= e(SP_ROOT) ?>/cron.php</code> ekleyin.</div>
<?php else: ?>
  <?php foreach ($errors as $er): ?><div class="err"><?= e($er) ?></div><?php endforeach; ?>
  <fieldset><legend>Sunucu kontrolü</legend><table>
  <?php foreach ($req as [$name, $ok, $note]): ?><tr><td><?= e($name) ?></td><td class="<?= $ok ? 'y' : 'n' ?>"><?= $ok ? '✔' : '✘' ?> <?= e($note) ?></td></tr><?php endforeach; ?>
  </table></fieldset>
  <form method="post" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e($_SESSION['install_csrf']) ?>">
    <fieldset><legend>Site</legend>
      <label>Site adresi</label><input name="url" value="<?= e($in('url', $guessUrl)) ?>" required>
      <label>Mağaza adı</label><input name="site_name" value="<?= e($in('site_name', 'Süpürgeci')) ?>" required>
    </fieldset>
    <fieldset><legend>Veritabanı (cPanel › MySQL Veritabanları)</legend>
      <label>Sunucu</label><input name="db_host" value="<?= e($in('db_host', 'localhost')) ?>" required>
      <label>Veritabanı adı</label><input name="db_name" value="<?= e($in('db_name')) ?>" required>
      <label>Kullanıcı</label><input name="db_user" value="<?= e($in('db_user')) ?>" required>
      <label>Şifre</label><input name="db_pass" type="password">
    </fieldset>
    <fieldset><legend>Yönetici hesabı</legend>
      <label>Ad soyad</label><input name="admin_name" value="<?= e($in('admin_name')) ?>" required>
      <label>E-posta</label><input name="admin_email" type="email" value="<?= e($in('admin_email')) ?>" required>
      <label>Şifre (en az 10 karakter)</label><input name="admin_pass" type="password" minlength="10" required>
    </fieldset>
    <button type="submit">Kur</button>
  </form>
<?php endif; ?>
</div></body></html>
