<?php /** Kurye paneli (telefon için sade sayfa). @var array $c @var array $orders @var array $flash */
use Sp\Modules\Crm\Crm; ?>
<!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Kurye · <?= e(setting('site.name', 'Süpürgeci')) ?></title>
<style>
body{font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;margin:0;background:#f5f8fc;color:#0b1f3a}
header{background:#0b1f3a;color:#fff;padding:14px 16px}header b{font-size:18px}
main{padding:12px;max-width:640px;margin:0 auto;display:flex;flex-direction:column;gap:12px}
.o{background:#fff;border:1px solid #e3e9f1;border-radius:14px;padding:14px}
.o h2{margin:0 0 6px;font-size:17px;display:flex;justify-content:space-between;gap:8px}
.tag{font-size:12px;background:#e8f6fc;border-radius:99px;padding:3px 10px;font-weight:600}
.done{opacity:.6}
.btn{display:block;width:100%;padding:14px;border:0;border-radius:10px;font-size:16px;font-weight:600;margin-top:10px;cursor:pointer}
.b1{background:#0877b8;color:#fff}.b2{background:#0e9f6e;color:#fff}
a{color:#0877b8}.msg{padding:10px 12px;border-radius:10px;background:#e7f7ef}.msg.error{background:#fdecea}
.muted{color:#5d6e86;font-size:14px}
</style></head>
<body>
<header><b><?= e(setting('site.name', 'Süpürgeci')) ?></b> · <?= e($c['name']) ?></header>
<main>
    <?php foreach ($flash as $f): ?><div class="msg <?= e((string) ($f['type'] ?? '')) ?>"><?= e((string) ($f['message'] ?? '')) ?></div><?php endforeach; ?>
    <?php foreach ($orders as $o): $a = $o['address']; $addr = trim(($a['address'] ?? '') . ' ' . ($a['district'] ?? '') . ' / ' . ($a['city'] ?? '')); ?>
        <section class="o <?= $o['courier_status'] === 'delivered' ? 'done' : '' ?>">
            <h2><span><?= e($o['number']) ?></span><span class="tag"><?= e(Crm::COURIER_STATUSES[$o['courier_status']] ?? $o['courier_status']) ?></span></h2>
            <div><b><?= e(trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? ''))) ?></b></div>
            <div><?= e($addr) ?></div>
            <?php if (!empty($a['phone'])): ?><div><a href="tel:<?= e(preg_replace('/[^\d+]/', '', (string) $a['phone'])) ?>"><?= e((string) $a['phone']) ?></a></div><?php endif; ?>
            <div><a href="https://www.google.com/maps/search/?api=1&query=<?= e(rawurlencode($addr)) ?>" target="_blank" rel="noopener">Haritada aç</a></div>
            <?php if (trim((string) $o['customer_note']) !== ''): ?><p class="muted">Not: <?= e((string) $o['customer_note']) ?></p><?php endif; ?>
            <?php if ($o['courier_status'] === 'assigned'): ?>
                <form method="post" action="<?= e(url('/kurye/' . $c['token'] . '/' . $o['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="status" value="on_way"><button class="btn b1">Yola çıktım</button></form>
            <?php endif; ?>
            <?php if (in_array($o['courier_status'], ['assigned', 'on_way'], true)): ?>
                <form method="post" action="<?= e(url('/kurye/' . $c['token'] . '/' . $o['id'])) ?>" onsubmit="return confirm('Teslim edildi olarak işaretlensin mi?')"><?= csrf_field() ?><input type="hidden" name="status" value="delivered"><button class="btn b2">Teslim ettim</button></form>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <?php if (!$orders): ?><p class="muted">Size atanmış teslimat yok.</p><?php endif; ?>
</main>
</body></html>
