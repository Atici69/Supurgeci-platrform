<?php /** @var string $subject @var string $body */ ?>
<!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?= e($subject) ?></title></head>
<body style="margin:0;background:#f5f8fc;font-family:Arial,Helvetica,sans-serif;color:#0b1f3a">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8fc;padding:24px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:12px;overflow:hidden">
<tr><td style="background:#0b1f3a;padding:18px 24px;color:#fff;font-size:20px;font-weight:bold"><?= e(setting('site.name', 'Süpürgeci')) ?></td></tr>
<tr><td style="padding:24px;font-size:15px;line-height:1.6"><?= $body ?></td></tr>
<tr><td style="padding:16px 24px;background:#f0f4f9;font-size:12px;color:#5d6e86">
<?= e(setting('site.company', setting('site.name', 'Süpürgeci'))) ?><?= setting('site.phone') ? ' · ' . e(setting('site.phone')) : '' ?><?= setting('site.email') ? ' · ' . e(setting('site.email')) : '' ?><br>
<a href="<?= e(url('/')) ?>" style="color:#0877b8"><?= e(preg_replace('~^https?://~', '', rtrim(url('/'), '/'))) ?></a>
</td></tr></table></td></tr></table>
</body></html>
