<?php
/** @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$banners = array_slice($store->sliders('campaign'), 0, 4);
if (!$banners) {
    return;   // gerçek kampanya görseli yoksa bölüm gösterilmez
}
?>
<section class="container section">
    <div class="banner-row">
        <?php foreach ($banners as $s): ?>
            <a class="banner <?= e($s['theme']) ?>" href="<?= e($s['link'] ? url($s['link']) : '#') ?>">
                <img src="<?= e($store->img($s['image'], 'large')) ?>" alt="<?= e($s['title']) ?>" loading="lazy" width="800" height="400">
                <?php if ($s['title']): ?><div class="banner-text"><h3><?= e($s['title']) ?></h3><?php if ($s['subtitle']): ?><span><?= e($s['subtitle']) ?></span><?php endif; ?></div><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>
