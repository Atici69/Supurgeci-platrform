<?php
/** @var array $p ürün satırı (Catalog::query) @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
use Sp\Modules\Catalog\Catalog;

$url = Catalog::productUrl($p);
$disc = Catalog::discountPercent($p);
$inStock = Catalog::inStock($p);
$free = $store->freeShippingLimit();
?>
<article class="card-p">
    <a class="card-media" href="<?= e($url) ?>" tabindex="-1" aria-hidden="true">
        <?php if ($p['image']): ?>
            <?php if (!empty($p['image2'])): ?><img class="img2" src="<?= e($store->productImg($p['image2'], 'medium')) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="400" height="400"><?php endif; ?>
            <img class="img1 <?= !empty($p['image2']) ? 'has2' : '' ?>" src="<?= e($store->productImg($p['image'], 'medium')) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="400" height="400">
        <?php else: ?>
            <span class="noimg-p">Ürün fotoğrafı hazırlanıyor</span>
        <?php endif; ?>
        <?php if (!$inStock): ?><span class="soldout">Tükendi</span><?php endif; ?>
    </a>
    <div class="badges">
        <?php if ($disc >= 3): ?><span class="badge b-sale">%<?= $disc ?> indirim</span><?php endif; ?>
        <?php if ($p['item_condition'] === 'used'): ?><span class="badge b-used">İkinci el</span><?php elseif ($p['item_condition'] === 'refurbished'): ?><span class="badge b-used">Yenilenmiş</span><?php endif; ?>
        <?php if ($free > 0 && (float) $p['price'] >= $free): ?><span class="badge b-ship">Ücretsiz kargo</span><?php endif; ?>
    </div>
    <button class="fav" type="button" aria-label="Favorilere ekle" data-fav="<?= (int) $p['id'] ?>"><?= ic('heart', 18) ?></button>
    <div class="card-body">
        <?php if (!empty($p['brand_name'])): ?><span class="card-brand"><?= e($p['brand_name']) ?></span><?php endif; ?>
        <a class="card-title" href="<?= e($url) ?>"><?= e($p['name']) ?></a>
        <?php $low = $store->lowStockLimit(); if ($low > 0 && $inStock && $p['track_stock'] && (int) $p['stock'] > 0 && (int) $p['stock'] <= $low): ?><span class="stock-low">Son <?= (int) $p['stock'] ?> ürün</span><?php endif; ?>
        <div class="price <?= $disc ? 'sale' : '' ?>">
            <?php if ($disc): ?><s><?= e(money(Catalog::comparePrice($p))) ?></s><?php endif; ?>
            <b><?= e(money($p['price'])) ?></b>
        </div>
        <form class="card-foot" method="post" action="<?= e(url('/sepet/ekle')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
            <?php if ($inStock): ?>
                <button class="btn btn-primary" type="submit"><?= ic('cart', 18) ?> Sepete ekle</button>
            <?php else: ?>
                <a class="btn btn-light" href="<?= e($url) ?>">Gelince haber ver</a>
            <?php endif; ?>
        </form>
    </div>
</article>
