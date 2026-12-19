<?php /** @var array $b @var \Sp\Modules\Storefront\Storefront $store */ use Sp\Modules\Catalog\Catalog; ?>
<div class="bundle">
    <div class="bundle-head"><b><?= e($b['name']) ?></b> <span class="badge b-sale">%<?= e(rtrim(rtrim(number_format((float) $b['discount_percent'], 2, '.', ''), '0'), '.')) ?> takım indirimi</span></div>
    <ul class="bundle-items">
        <?php foreach ($b['items'] as $it): ?>
            <li><a href="<?= e(Catalog::productUrl($it)) ?>"><?php if ($it['image']): ?><img src="<?= e($store->img($it['image'], 'thumb')) ?>" alt="" width="48" height="48" loading="lazy"><?php endif; ?>
                <span><?= $it['qty'] > 1 ? (int) $it['qty'] . ' × ' : '' ?><?= e($it['name']) ?></span></a><span class="muted small"><?= e(money((float) $it['price'] * $it['qty'])) ?></span></li>
        <?php endforeach; ?>
    </ul>
    <div class="bundle-foot">
        <div class="price sale"><s><?= e(money($b['total'])) ?></s> <b><?= e(money($b['bundle_price'])) ?></b> <span class="muted small"><?= e(money($b['saving'])) ?> kazancınız</span></div>
        <form method="post" action="<?= e(url('/takim/' . $b['id'] . '/sepete')) ?>"><?= csrf_field() ?><button class="btn btn-light">Takımı sepete ekle</button></form>
    </div>
</div>
