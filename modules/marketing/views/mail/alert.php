<?php /** @var array $a @var array $p @var string $url */ ?>
<p>Merhaba,</p>
<?php if ($a['type'] === 'stock'): ?>
    <p>Haber vermemizi istediğiniz <strong><?= e($p['name']) ?></strong> yeniden stokta.</p>
<?php else: ?>
    <p>Takip ettiğiniz <strong><?= e($p['name']) ?></strong> ürününün fiyatı <?= e(money((float) $a['price_at'])) ?> iken <strong><?= e(money((float) $p['price'])) ?></strong> oldu.</p>
<?php endif; ?>
<p><a href="<?= e($url) ?>" style="display:inline-block;background:#0877b8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600">Ürünü gör</a></p>
<p style="color:#64748b;font-size:12px">Bu e-postayı ürün sayfasında alarm kurduğunuz için aldınız. Bu alarm bir kez gönderilir. <a href="<?= e(url('/alarm/iptal/' . $a['token'])) ?>" style="color:#64748b">Alarmı iptal et</a></p>
