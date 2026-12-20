<?php
/** @var array $section @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
$tiles = $store->categoryTiles((int) ($section['config']['limit'] ?? 8));
$big = $store->bigCategories();
if (!$tiles && !$big) {
    return;
}
?>
<section class="container section">
    <div class="section-head"><div><h2><?= e($section['title']) ?></h2><p>Robotun ve süpürgen için ihtiyacın olan her şey</p></div><a class="more" href="<?= e(url('/urunler')) ?>">Tüm ürünler →</a></div>
    <?php if ($big): ?>
    <div class="cat-big">
        <?php foreach ($big as $c): ?>
            <a class="cat-big-tile" href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>">
                <div class="cb-text">
                    <h3><?= e($c['name']) ?></h3>
                    <p><?= e($c['tagline']) ?></p>
                    <span class="cb-count"><?= $c['product_count'] ? (int) $c['product_count'] . ' ürün' : 'Yakında' ?></span>
                    <span class="btn btn-primary cb-go">Tümünü gör →</span>
                </div>
                <?php if ($c['image']): ?><img src="<?= e($store->productImg($c['image'], 'large')) ?>" alt="<?= e($c['name']) ?>" loading="lazy" width="320" height="320"><?php else: ?><span class="noimg" aria-hidden="true"></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="cat-grid">
        <?php foreach ($tiles as $c): ?>
            <a class="cat-tile" href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>">
                <div><h3><?= e($c['name']) ?></h3><span><?= $c['product_count'] ? (int) $c['product_count'] . ' ürün' : 'Yakında' ?></span><span class="go">Keşfet →</span></div>
                <?php if ($c['image']): ?><img src="<?= e($store->img($c['image'], 'thumb')) ?>" alt="" loading="lazy" width="112" height="112"><?php else: ?><span class="noimg" aria-hidden="true"></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>
