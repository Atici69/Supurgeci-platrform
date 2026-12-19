<!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e(setting('site.name', 'Süpürgeci')) ?> · Kısa bir bakımdayız</title>
<link rel="stylesheet" href="<?= e(asset('themes/supurgeci/assets/css/fonts.css')) ?>"><link rel="stylesheet" href="<?= e(asset('themes/supurgeci/assets/css/store.css')) ?>"></head>
<body style="display:grid;place-items:center;min-height:100vh;padding:24px">
<div class="page-box" style="text-align:center;max-width:560px">
    <img src="<?= e(asset('themes/supurgeci/assets/img/logo.svg')) ?>" alt="<?= e(setting('site.name', 'Süpürgeci')) ?>" style="height:56px;margin:0 auto 20px">
    <h1>Kısa bir bakımdayız</h1>
    <p class="muted">Mağazamızı yeniliyoruz. Kısa süre içinde tekrar buradayız.</p>
    <?php if ($n = preg_replace('/\D/', '', setting('site.whatsapp'))): ?><a class="btn btn-wa" href="https://wa.me/<?= e($n) ?>" rel="noopener">WhatsApp'tan bize yaz</a><?php endif; ?>
</div>
</body></html>
