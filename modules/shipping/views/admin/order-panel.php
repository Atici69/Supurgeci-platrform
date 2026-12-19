<?php /** @var array $o @var array $active @var string $default @var array $shipments */
$st = ['pending' => 'Bekliyor', 'created' => 'Oluşturuldu', 'in_transit' => 'Yolda', 'delivered' => 'Teslim edildi', 'returned' => 'İade', 'failed' => 'Hata', 'cancelled' => 'İptal']; ?>
<section class="card">
    <h2>Kargo gönderisi</h2>
    <?php foreach ($shipments as $s): ?>
        <p class="small"><strong><?= e(Sp\Modules\Shipping\Module::label($s['carrier'])) ?></strong> · <?= e($st[$s['status']] ?? $s['status']) ?>
            <?= $s['tracking_number'] !== '' ? '· ' . e($s['tracking_number']) : '' ?>
            <?= $s['label_url'] !== '' && str_starts_with($s['label_url'], 'https://') ? '· <a href="' . e($s['label_url']) . '" target="_blank" rel="noopener">Barkod ↗</a>' : '' ?>
            <?= $s['last_event'] !== '' ? '<br><span class="muted">' . e($s['last_event']) . '</span>' : '' ?>
            <?= $s['status'] === 'failed' ? '<br><span class="text-danger">' . e(mb_substr((string) $s['error'], 0, 200)) . '</span>' : '' ?></p>
    <?php endforeach; ?>
    <?php if ($o['tracking_number'] === '' && !in_array($o['status'], ['cancelled', 'refunded', 'delivered', 'completed'], true)): ?>
        <?php if ($active): ?>
            <form class="form" method="post" action="<?= e(url('/yonetim/kargo/gonderi/' . $o['id'])) ?>">
                <?= csrf_field() ?>
                <label>Firma<select name="carrier"><?php foreach ($active as $code => $label): ?><option value="<?= e($code) ?>" <?= $default === $code ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
                <div class="form-actions"><button class="btn btn-primary">Gönderi oluştur</button></div>
            </form>
        <?php else: ?>
            <p class="muted small">API'si açık kargo firması yok. Takip numarasını yukarıdan girin ya da <a href="<?= e(url('/yonetim/kargo')) ?>">kargo entegrasyonundan</a> firmayı açın.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>
