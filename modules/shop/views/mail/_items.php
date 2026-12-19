<?php /** @var array $o */ ?>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:14px;margin:12px 0">
<?php foreach ($o['items'] as $i): ?>
<tr style="border-bottom:1px solid #e3e9f1"><td><?= e($i['name']) ?><?= $i['variant_label'] ? '<br><span style="color:#5d6e86">' . e($i['variant_label']) . '</span>' : '' ?></td><td align="right" style="white-space:nowrap"><?= (int) $i['qty'] ?> × <?= e(money((float) $i['unit_price'])) ?></td></tr>
<?php endforeach; ?>
<tr><td align="right">Ara toplam</td><td align="right"><?= e(money((float) $o['subtotal'])) ?></td></tr>
<?php if ((float) $o['discount_total'] > 0): ?><tr><td align="right">İndirim</td><td align="right">−<?= e(money((float) $o['discount_total'])) ?></td></tr><?php endif; ?>
<?php if ((int) $o['points_used'] > 0): ?><tr><td align="right">Süpürgeci puanı</td><td align="right">−<?= e(money((float) $o['points_used'])) ?></td></tr><?php endif; ?>
<tr><td align="right">Kargo</td><td align="right"><?= (float) $o['shipping_total'] > 0 ? e(money((float) $o['shipping_total'])) : 'Ücretsiz' ?></td></tr>
<?php if ((float) $o['fee_total'] != 0): ?><tr><td align="right"><?= (float) $o['fee_total'] > 0 ? 'Ödeme ek ücreti' : 'Ödeme indirimi' ?></td><td align="right"><?= e(money((float) $o['fee_total'])) ?></td></tr><?php endif; ?>
<tr><td align="right"><strong>Toplam (KDV dahil)</strong></td><td align="right"><strong><?= e(money((float) $o['grand_total'])) ?></strong></td></tr>
</table>
