<?php /** @var array $rr @var string $label @var string $note */ ?>
<p>Merhaba,</p>
<p><strong><?= e($rr['number']) ?></strong> siparişinizdeki <strong><?= e($rr['item_name'] ?? 'ürün') ?></strong> için <?= $rr['type'] === 'exchange' ? 'değişim' : 'iade' ?> talebinizin durumu: <strong><?= e($label) ?></strong>.</p>
<?php if ($note !== ''): ?><p style="background:#f0f4f9;padding:12px;border-radius:8px"><?= nl2br(e($note)) ?></p><?php endif; ?>
<p><a href="<?= e(url('/siparis/' . $rr['track_token'])) ?>" style="color:#0877b8">Siparişimi görüntüle</a></p>
