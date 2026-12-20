<?php
/** @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
$slides = $store->sliders('hero');
$side = array_slice($store->sliders('side'), 0, 2);
$featured = $slides ? [] : ($store->products('one-cikan', 1) ?: $store->products('cok-satan', 1));
$fp = $featured[0] ?? null;
$hasText = fn(array $s): bool => $s['show_text'] && ($s['title'] || $s['subtitle']);
$allImage = $slides && !array_filter($slides, $hasText);
$allMobile = $slides && !array_filter($slides, fn($s) => !$s['mobile_image']);
// Görselin metni sayfada zaten yazıyorsa alt boş kalır (ekran okuyucu iki kez okumasın); yalnızca görselse başlık ya da genel bir ad verilir.
$alt = fn(array $s, int $i): string => $hasText($s) ? '' : ((string) $s['title'] !== '' ? (string) $s['title'] : 'Süpürgeci kampanya ' . ($i + 1));
$open = fn(array $s, string $class): string => $s['link']
    ? '<a class="' . e($class) . '" href="' . e(url($s['link'])) . '">'
    : '<div class="' . e($class) . '">';
$close = fn(array $s): string => $s['link'] ? '</a>' : '</div>';
?>
<div class="container">
<section class="hero" aria-label="Kampanyalar">
    <?php if ($slides): ?>
        <div class="slider<?= $allImage ? ' ratio' : '' ?><?= $allImage && $allMobile ? ' has-mobile' : '' ?>">
            <div class="slides">
                <?php foreach ($slides as $i => $s): ?>
                    <?= $open($s, 'slide ' . $s['theme'] . ($hasText($s) ? '' : ' is-image')) ?>
                        <picture>
                            <?php if ($s['mobile_image']): ?><source media="(max-width: 768px)" srcset="<?= e($store->img($s['mobile_image'], 'large')) ?>"><?php endif; ?>
                            <img src="<?= e($store->img($s['image'], 'large')) ?>" alt="<?= e($alt($s, $i)) ?>" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?> width="1600" height="640">
                        </picture>
                        <?php if ($hasText($s)): ?>
                            <div class="slide-text">
                                <?php if ($s['title']): ?><h2><?= e($s['title']) ?></h2><?php endif; ?>
                                <?php if ($s['subtitle']): ?><p><?= e($s['subtitle']) ?></p><?php endif; ?>
                                <?php if ($s['button_text']): ?><span class="btn btn-primary"><?= e($s['button_text']) ?> <?= ic('arrow', 18) ?></span><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?= $close($s) ?>
                <?php endforeach; ?>
            </div>
            <?php if (count($slides) > 1): ?><div class="dots"><?php foreach ($slides as $i => $s): ?><button type="button" class="<?= $i ? '' : 'is-on' ?>" aria-label="<?= $i + 1 ?>. kampanya"></button><?php endforeach; ?></div><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="welcome">
            <div class="welcome-text">
                <span class="eyebrow">Robot ve dikey süpürge uzmanı</span>
                <h1>Robotun için doğru parça, uymazsa ücretsiz değişim</h1>
                <p>Robot süpürge, dikey süpürge, yedek parça ve ikinci el robotlar tek yerde. Modelini yaz, doğru ürünü bul; emin değilsen WhatsApp'tan sor.</p>
                <div class="btns">
                    <a class="btn btn-primary btn-lg" href="<?= e(url('/urunler')) ?>">Ürünleri keşfet <?= ic('arrow', 18) ?></a>
                    <a class="btn btn-light btn-lg" href="<?= e(url('/robotunu-sat')) ?>"><?= ic('recycle', 18) ?> Robotunu sat</a>
                </div>
            </div>
            <?php if ($fp && $fp['image']): ?>
                <a class="welcome-product" href="<?= e(\Sp\Modules\Catalog\Catalog::productUrl($fp)) ?>">
                    <img src="<?= e($store->img($fp['image'], 'medium')) ?>" alt="<?= e($fp['name']) ?>" width="400" height="400">
                    <strong><?= e($fp['name']) ?></strong>
                    <em><?= e(money($fp['price'])) ?></em>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($side): ?>
        <div class="side-banners">
            <?php foreach ($side as $i => $s): ?>
                <?= $open($s, 'banner ' . $s['theme'] . ($hasText($s) ? '' : ' is-image')) ?>
                    <img src="<?= e($store->img($s['image'], 'medium')) ?>" alt="<?= e($alt($s, $i)) ?>" loading="lazy" width="700" height="300">
                    <?php if ($hasText($s)): ?><div class="banner-text"><h3><?= e($s['title']) ?></h3><?php if ($s['button_text']): ?><span><?= e($s['button_text']) ?> →</span><?php endif; ?></div><?php endif; ?>
                <?= $close($s) ?>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="side-tiles">
            <a class="side-tile sky" href="<?= e(url('/kategori/yedek-parca-ve-aksesuar')) ?>">
                <div><h3>Yedek parça ve aksesuar</h3><p>Fırça, filtre, paspas, toz torbası ve batarya</p></div>
                <span class="btn btn-navy" style="align-self:flex-start">Parçanı bul <?= ic('arrow', 18) ?></span>
            </a>
            <a class="side-tile navy" href="<?= e(url('/ikinci-el')) ?>">
                <div><h3>İkinci el robotlar</h3><p>Kondisyonu açıkça yazılmış, uygun fiyatlı robotlar</p></div>
                <span class="btn btn-primary" style="align-self:flex-start">İncele <?= ic('arrow', 18) ?></span>
            </a>
        </div>
    <?php endif; ?>
</section>
</div>
