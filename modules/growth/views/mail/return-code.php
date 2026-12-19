<?php /** @var array $rr @var string $code @var string $carrier @var string $url */ ?>
<p>Merhaba,</p>
<p><strong><?= e($rr['number']) ?></strong> siparişinizdeki <strong><?= e($rr['item_name'] ?? 'ürün') ?></strong> için <?= ($rr['type'] ?? '') === 'exchange' ? 'değişim' : 'iade' ?> gönderiminizi ücretsiz yapabilirsiniz.</p>
<p style="background:#f0f4f9;padding:14px;border-radius:8px;font-size:18px">Kargo kodu: <strong><?= e($code) ?></strong><?= $carrier !== '' ? '<br><span style="font-size:14px">' . e($carrier) . ' şubesine</span>' : '' ?></p>
<p>Ürünü kutusuyla paketleyip şubede bu kodu söylemeniz yeterli.</p>
<p><a href="<?= e($url) ?>" style="color:#0877b8">Siparişimi görüntüle</a></p>
