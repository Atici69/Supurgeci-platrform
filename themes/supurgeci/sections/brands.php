<?php
/** @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$brands = array_values(array_filter($store->brands(), fn($b) => (int) $b['product_count'] > 0 || $b['featured']));
if (!$brands) {
    return;
}
?>
<section class="container section">
    <div class="section-head"><h2><?= e($section['title']) ?></h2><a class="more" href="<?= e(url('/markalar')) ?>">Tüm markalar →</a></div>
    <div class="brand-strip">
        <?php foreach (array_slice($brands, 0, 12) as $b): ?>
            <a href="<?= e(\Sp\Modules\Catalog\Catalog::brandUrl($b)) ?>" title="<?= e($b['name']) ?>">
                <?php if ($b['logo']): ?><img src="<?= e($store->img($b['logo'], 'thumb')) ?>" alt="<?= e($b['name']) ?>" loading="lazy"><?php else: ?><?= e($b['name']) ?><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>
