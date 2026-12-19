<?php
/** Yedek parça marka kartı. @var array $b @var \Sp\Modules\Storefront\Storefront $store */
$color = $b['color'] ?: 'var(--action)';
$url = \Sp\Modules\Compat\Compat::brandUrl($b);
?>
<a class="brand-card" href="<?= e($url) ?>" style="--bc: <?= e($color) ?>">
    <div class="bc-text">
        <?php if ($b['logo']): ?><img class="bc-logo" src="<?= e($store->img($b['logo'], 'thumb')) ?>" alt="" loading="lazy"><?php endif; ?>
        <h3><span><?= e($b['name']) ?></span> Yedek Parçalar</h3>
        <span class="bc-btn">Ürünleri incele</span>
    </div>
    <div class="bc-media">
        <?php if ($b['card_image']): ?>
            <img src="<?= e($store->img($b['card_image'], 'medium')) ?>" alt="<?= e($b['name']) ?> yedek parçaları" loading="lazy">
        <?php elseif ($b['photos']): ?>
            <?php foreach ($b['photos'] as $ph): ?><img src="<?= e($store->img($ph, 'thumb')) ?>" alt="" loading="lazy"><?php endforeach; ?>
        <?php elseif ($b['model_names']): ?>
            <ul class="bc-models"><?php foreach ($b['model_names'] as $mn): ?><li><?= e($mn) ?></li><?php endforeach; ?><?php if ((int) $b['model_count'] > count($b['model_names'])): ?><li class="more">+<?= (int) $b['model_count'] - count($b['model_names']) ?> model</li><?php endif; ?></ul>
        <?php endif; ?>
    </div>
</a>
