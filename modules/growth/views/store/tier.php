<?php /** @var array $t */ ?>
<section class="box tier">
    <p><b><?= e($t['name']) ?> üye</b><?= (float) $t['multiplier'] > 1 ? ' · alışverişlerinden ' . e(rtrim(rtrim(number_format((float) $t['multiplier'], 2, ',', ''), '0'), ',')) . ' kat puan kazanıyorsun' : '' ?></p>
    <?php if ($t['next']): $left = max(0, $t['next']['min'] - $t['spent']); ?>
        <p class="muted small"><?= e(money($left)) ?> daha alışveriş yaparsan <?= e($t['next']['name']) ?> üye olursun (son 12 ay).</p>
        <div class="deal-left"><i style="--p:<?= (int) min(100, max(3, round(100 * $t['spent'] / max(1, $t['next']['min'])))) ?>%"></i></div>
    <?php endif; ?>
</section>
