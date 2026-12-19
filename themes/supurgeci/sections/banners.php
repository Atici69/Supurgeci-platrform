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
            <?php $txt = $s['show_text'] && $s['title']; ?>
            <a class="banner <?= e($s['theme']) ?><?= $txt ? '' : ' is-image' ?>" href="<?= e($s['link'] ? url($s['link']) : '#') ?>">
                <img src="<?= e($store->img($s['image'], 'large')) ?>" alt="<?= e($s['title']) ?>" loading="lazy" width="1750" height="750">
                <?php if ($txt): ?><div class="banner-text"><h3><?= e($s['title']) ?></h3><?php if ($s['subtitle']): ?><span><?= e($s['subtitle']) ?></span><?php endif; ?></div><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>
