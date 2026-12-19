<?php /** @var array $o */ ?>
<p>Yeni sipariş: <strong><?= e($o['number']) ?></strong> · <?= e($o['customer_name']) ?> · <?= e($o['payment_method']) ?> · <?= e($o['payment_status']) ?></p>
<?= $this->insert('shop::mail/_items', ['o' => $o]) ?>
<?php if ($o['customer_note'] !== ''): ?><p><strong>Müşteri notu:</strong> <?= e($o['customer_note']) ?></p><?php endif; ?>
<p><a href="<?= e(url('/yonetim/siparisler/' . $o['id'])) ?>">Yönetimde aç</a></p>
