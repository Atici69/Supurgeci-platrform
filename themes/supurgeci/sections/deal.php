<?php
/** Saatlik fırsat ürünü: geri sayım ve kalan adet. @var array $section @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
use Sp\Modules\Catalog\Catalog;

if (!app()->container->has('deals')) {
    return;
}
$dealSvc = app()->container->get('deals');
$deals = $dealSvc->showcase(method_exists($dealSvc, 'showcaseLimit') ? $dealSvc->showcaseLimit((int) ($section['config']['limit'] ?? 2)) : (int) ($section['config']['limit'] ?? 2));
if (!$deals) {
    return;
}
$marquee = count($deals) >= 3;
$repeat = $marquee ? max(1, (int) ceil(8 / count($deals))) : 1;   // şeridin yarısında en az 8 kart olsun (geniş ekranda boşluk kalmasın)
$copies = $marquee ? $repeat * 2 : 1;                                // iki eş yarı: CSS kaydırması -%50'de başa döner   // 3 ve üstü fırsat: sağa doğru kayan şerit (üstüne gelince durur, oklarla ve parmakla kaydırılır)
?>
<section class="container section deal-sec">
    <div class="section-head"><h2><?= e($section['title'] ?: '2 Saatlik Fırsat') ?></h2>
        <div class="deal-head-tools">
            <a class="more" href="<?= e(url('/firsatlar')) ?>">Tümünü gör →</a>
            <?php if ($marquee): ?><button type="button" class="deal-nav" data-deal-prev aria-label="Önceki fırsatlar">&#8249;</button><button type="button" class="deal-nav" data-deal-next aria-label="Sonraki fırsatlar">&#8250;</button><?php endif; ?>
        </div></div>
    <?php if ($marquee): ?><div class="deal-marquee" data-deal-strip tabindex="0" aria-label="Fırsat ürünleri, kaydırılabilir"><div class="deal-shift"><div class="deal-track" style="--deal-dur:<?= max(30, count($deals) * $repeat * 2 * 5) ?>s"><?php else: ?><div class="deal-grid deal-n<?= count($deals) ?>"><?php endif; ?>
    <?php for ($copy = 0; $copy < $copies; $copy++): $clone = $copy > 0; foreach ($deals as $d): $url = Catalog::productUrl($d); $disc = (float) $d['original_price'] > 0 ? (int) round((1 - (float) $d['deal_price'] / (float) $d['original_price']) * 100) : 0; ?>
        <?php $skip = $clone ? ' tabindex="-1"' : ''; /* kopya: ekran okuyucu ve Tab atlar, fare ve parmakla tıklanır */ ?>
        <article class="deal<?= $marquee ? ' deal-card' : '' ?>"<?= $clone ? ' aria-hidden="true" data-clone' : '' ?>>
            <a class="deal-media" href="<?= e($url) ?>"<?= $skip ?>>
                <?php if ($d['image']): ?><img src="<?= e($store->productImg($d['image'], 'medium')) ?>" alt="<?= e($d['name']) ?>" loading="lazy" width="400" height="400"><?php else: ?><span class="noimg-p">Ürün fotoğrafı hazırlanıyor</span><?php endif; ?>
                <?php if ($disc >= 1): ?><span class="badge b-sale">%<?= $disc ?> indirim</span><?php endif; ?>
            </a>
            <div class="deal-body">
                <span class="deal-kicker"><?= e($d['title'] !== '' ? $d['title'] : 'Fırsat bitimine') ?></span>
                <div class="countdown deal-clock" data-end="<?= e(date('c', (int) $d['ends_ts'])) ?>" aria-label="Kalan süre"><span>--</span>:<span>--</span>:<span>--</span></div>
                <?php if (!empty($d['brand_name'])): ?><span class="card-brand"><?= e($d['brand_name']) ?></span><?php endif; ?>
                <a class="deal-title" href="<?= e($url) ?>"<?= $skip ?>><?= e($d['name']) ?></a>
                <div class="price sale"><s><?= e(money((float) $d['original_price'])) ?></s> <b><?= e(money((float) $d['deal_price'])) ?></b></div>
                <?php if ($d['left'] !== null): $cap = (int) $d['stock_limit'] > 0 ? (int) $d['stock_limit'] : max((int) $d['left'] + (int) $d['sold'], 1); ?>
                    <div class="deal-left"><span>Son <b><?= (int) $d['left'] ?></b> ürün</span><i style="--p:<?= max(4, min(100, (int) round(100 * (int) $d['left'] / max(1, $cap)))) ?>%"></i></div>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/sepet/ekle')) ?>"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $d['product_id'] ?>">
                    <button class="btn btn-primary" type="submit"<?= $skip ?> <?= $d['left'] === 0 ? 'disabled' : '' ?>><?= ic('cart', 18) ?> <?= $d['left'] === 0 ? 'Tükendi' : 'Sepete ekle' ?></button></form>
            </div>
        </article>
    <?php endforeach; endfor; ?>
    <?php if ($marquee): ?></div></div></div><?php else: ?></div><?php endif; ?>
</section>
