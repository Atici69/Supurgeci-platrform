<?php /** Sepet/ödeme tutar özeti. @var array $totals */ ?>
<dl class="totals">
    <div><dt>Ürünler (<?= (int) $totals['count'] ?> adet)</dt><dd><?= e(money($totals['subtotal'])) ?></dd></div>
    <?php foreach ($totals['discounts'] as $d): ?><div class="disc"><dt><?= e($d['label']) ?></dt><dd>−<?= e(money((float) $d['amount'])) ?></dd></div><?php endforeach; ?>
    <?php if ($totals['points'] > 0): ?><div class="disc"><dt>Süpürgeci puanı</dt><dd>−<?= e(money((float) $totals['points'])) ?></dd></div><?php endif; ?>
    <div><dt>Kargo</dt><dd><?= $totals['shipping'] > 0 ? e(money($totals['shipping'])) : '<span class="free">Ücretsiz</span>' ?></dd></div>
    <?php if ($totals['payment_fee'] != 0): ?><div class="<?= $totals['payment_fee'] < 0 ? 'disc' : '' ?>"><dt><?= $totals['payment_fee'] > 0 ? 'Ödeme ek ücreti' : 'Ödeme indirimi' ?></dt><dd><?= e(money($totals['payment_fee'])) ?></dd></div><?php endif; ?>
    <div class="grand"><dt>Toplam</dt><dd><?= e(money($totals['grand'])) ?></dd></div>
    <p class="muted small">KDV dahildir (<?= e(money($totals['tax'])) ?>).</p>
</dl>
