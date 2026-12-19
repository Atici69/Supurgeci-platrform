<?php /** @var array $codes @var \Sp\Modules\Growth\Growth $g */ ?>
<section class="box">
    <h2>Ücretsiz gönderim kodu</h2>
    <?php foreach ($codes as $c): ?>
        <p><?= e($c['name'] ?? 'Ürün') ?> için <?= $c['type'] === 'exchange' ? 'değişim' : 'iade' ?> kodunuz: <b class="code"><?= e($c['return_code']) ?></b><?= $c['return_carrier'] !== '' ? ' · ' . e($g->carrierName((string) $c['return_carrier'])) . ' şubesine' : '' ?></p>
    <?php endforeach; ?>
    <p class="muted small">Ürünü kutusuyla paketleyip kargo şubesinde bu kodu söylemeniz yeterli, ücret ödemezsiniz.</p>
</section>
