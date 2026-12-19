<?php
/** @var array $section @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
$tiles = $store->categoryTiles((int) ($section['config']['limit'] ?? 8));
if (!$tiles) {
    return;
}
?>
<section class="container section">
    <div class="section-head"><div><h2><?= e($section['title']) ?></h2><p>Robotun ve süpürgen için ihtiyacın olan her şey</p></div><a class="more" href="<?= e(url('/urunler')) ?>">Tüm ürünler →</a></div>
    <div class="cat-grid">
        <?php foreach ($tiles as $c): ?>
            <a class="cat-tile" href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>">
                <div><h3><?= e($c['name']) ?></h3><span><?= $c['product_count'] ? (int) $c['product_count'] . ' ürün' : 'Yakında' ?></span><span class="go">Keşfet →</span></div>
                <?php if ($c['image']): ?><img src="<?= e($store->img($c['image'], 'thumb')) ?>" alt="" loading="lazy" width="112" height="112"><?php else: ?><span class="noimg" aria-hidden="true"></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>
