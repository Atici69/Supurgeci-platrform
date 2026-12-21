<?php
/** Ürün vitrini: sekmeli (config.tabs) veya tek filtre (config.filter). @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$cfg = $section['config'];
$limit = (int) ($cfg['limit'] ?? 20);
$tabs = $cfg['tabs'] ?? [($cfg['filter'] ?? 'cok-satan') => $section['title']];
$panels = [];
foreach ($tabs as $key => $label) {
    $rows = $store->products((string) $key, $limit);
    if ($rows) {
        $panels[$key] = ['label' => $label, 'rows' => $rows];
    }
}
if (!$panels) {
    return;
}
$uid = 'pv' . (int) $section['id'];
$more = ($cfg['filter'] ?? '') === 'used' ? url('/ikinci-el') : url('/urunler');
?>
<section class="container section" data-tabs>
    <div class="section-head">
        <h2><?= e($section['title']) ?></h2>
        <?php if (count($panels) > 1): ?>
            <div class="tabs" role="tablist">
                <?php $first = true; foreach ($panels as $key => $pnl): ?>
                    <button type="button" role="tab" data-tab="<?= e($uid . '-' . $key) ?>" class="<?= $first ? 'is-active' : '' ?>"><?= e($pnl['label']) ?></button>
                <?php $first = false; endforeach; ?>
            </div>
        <?php else: ?><a class="more" href="<?= e($more) ?>">Tümünü gör →</a><?php endif; ?>
    </div>
    <?php $first = true; foreach ($panels as $key => $pnl): ?>
        <div class="tab-panel <?= $first ? 'is-active' : '' ?>" id="<?= e($uid . '-' . $key) ?>" role="tabpanel">
            <div class="grid"><?php foreach ($pnl['rows'] as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
        </div>
    <?php $first = false; endforeach; ?>
</section>
