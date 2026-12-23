<?php
/**
 * Mağaza ana düzeni.
 * @var \Sp\Modules\Storefront\Storefront $store
 * @var string $title @var string $content
 */
require_once __DIR__ . '/icons.php';
$siteName = setting('site.name', 'Süpürgeci');
$pageTitle = isset($title) && $title !== '' ? ($title === $siteName || str_contains($title, $siteName) ? $title : $title . ' | ' . $siteName) : $siteName;
$desc = $description ?? setting('seo.description');
$menu = $store->menu();
$wa = $store->whatsappLink('Merhaba, Süpürgeci sitesinden yazıyorum.');
$flash = app()->session()->takeFlash();
$primary = setting('theme.primary');
if ($primary && preg_match('/^#[0-9a-f]{6}$/i', $primary)) {
    // Kurumsal renk düğmelerin zemini olur ve üstünde beyaz yazı durur. Renk çok açıksa yazı okunmaz;
    // beyazla en az 4.5:1 kontrast (WCAG AA) sağlanana kadar rengi koyulaştır.
    $lum = static function (array $c): float {
        $c = array_map(static fn($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    $rgb = array_map('hexdec', str_split(substr($primary, 1), 2));
    for ($i = 0; $i < 20 && 1.05 / ($lum($rgb) + 0.05) < 4.5; $i++) {
        $rgb = array_map(static fn($v) => (int) floor($v * 0.92), $rgb);
    }
    $primary = sprintf('#%02x%02x%02x', ...$rgb);
}
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($pageTitle) ?></title>
<?php if ($desc): ?><meta name="description" content="<?= e(mb_substr(strip_tags((string) $desc), 0, 300)) ?>"><?php endif; ?>
<?php if (!empty($keywords)): ?><meta name="keywords" content="<?= e(implode(', ', array_slice((array) $keywords, 0, 10))) ?>"><?php endif; ?>
<?php if (!empty($canonical)): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex, follow"><?php endif; ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<?php if ($desc): ?><meta property="og:description" content="<?= e(mb_substr(strip_tags((string) $desc), 0, 300)) ?>"><?php endif; ?>
<?php if (!empty($og_image)): ?><meta property="og:image" content="<?= e($og_image) ?>"><?php endif; ?>
<meta property="og:type" content="<?= isset($p) ? 'product' : 'website' ?>">
<meta name="theme-color" content="#0b1f3a">
<?php if ($v = setting('seo.google_verification')): ?><meta name="google-site-verification" content="<?= e($v) ?>"><?php endif; ?>
<link rel="icon" href="<?= e(asset('themes/supurgeci/assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(asset('themes/supurgeci/assets/img/apple-touch-icon.png')) ?>">
<link rel="preload" href="<?= e(url('themes/supurgeci/assets/fonts/poppins-400-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('themes/supurgeci/assets/css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('themes/supurgeci/assets/css/store.css')) ?>">
<?php if ($primary && preg_match('/^#[0-9a-f]{6}$/i', $primary) && strtolower($primary) !== '#0b5fff'): ?><style>:root{--action:<?= e($primary) ?>}</style><?php endif; ?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $siteName, 'url' => url('/'),
    'logo' => url('themes/supurgeci/assets/img/logo-original.webp')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?= $this->section('head') ?>
<?= implode('', (array) app()->events()->filter('storefront.head', [])) ?>
</head>
<body>
<a class="sr-only" href="#icerik">İçeriğe geç</a>

<div class="topbar">
    <div class="container">
        <div class="ticker" aria-live="polite">
            <?php foreach ($store->announcements() as $i => $a): ?><span class="<?= $i === 0 ? 'is-on' : '' ?>"><?= e($a) ?></span><?php endforeach; ?>
        </div>
        <nav aria-label="Yardım">
            <a href="<?= e(url('/siparis-takip')) ?>">Sipariş takibi</a>
            <a href="<?= e(url('/sss')) ?>">Yardım</a>
            <a href="<?= e(url('/sayfa/iletisim')) ?>">İletişim</a>
        </nav>
    </div>
</div>

<header class="hdr">
    <div class="container hdr-main">
        <button class="burger" type="button" data-open="#site-nav" aria-label="Menüyü aç"><?= ic('menu', 26) ?></button>
        <a class="logo" href="<?= e(url('/')) ?>" aria-label="<?= e($siteName) ?> ana sayfa"><img src="<?= e(asset('themes/supurgeci/assets/img/logo.svg')) ?>" alt="<?= e($siteName) ?>" width="244" height="52"></a>
        <form class="search" action="<?= e(url('/ara')) ?>" method="get" role="search" data-suggest="<?= e(url('/ara/oneri')) ?>">
            <label class="sr-only" for="q">Ürün ara</label>
            <input id="q" name="q" value="<?= e($query['q'] ?? '') ?>" placeholder="Robot modeli, parça veya marka ara (ör. Roborock S7 fırça)" autocomplete="off">
            <button type="submit" aria-label="Ara"><?= ic('search', 20) ?></button>
            <div class="suggest" role="listbox"></div>
        </form>
        <div class="hdr-actions">
            <?php if ($wa): ?><a class="hide-m" href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= ic('wa') ?><span><small>WhatsApp destek</small><b>Hemen yaz</b></span></a><?php endif; ?>
            <?php $me = isset($shopCustomer) && is_callable($shopCustomer) ? $shopCustomer() : null; ?>
            <a href="<?= e(url('/hesabim')) ?>"><?= ic('user') ?><span class="hide-m"><small>Hesabım</small><b><?= $me ? e(mb_strimwidth($me['first_name'], 0, 14, '…')) : 'Giriş yap' ?></b></span></a>
            <a class="hide-m" href="<?= e(url('/favoriler')) ?>" title="Favorilerim"><?= ic('heart') ?><span class="sr-only">Favorilerim</span></a>
            <a class="cart-link" href="<?= e(url('/sepet')) ?>"><?= ic('cart') ?><?php if ($n = $store->cartCount()): ?><span class="cart-count"><?= $n ?></span><?php endif; ?><span class="hide-m"><small>Sepetim</small><b>Sepete git</b></span></a>
        </div>
    </div>
</header>

<nav class="nav" id="site-nav" aria-label="Kategoriler">
    <div class="container">
        <div class="nav-all">
            <button type="button" aria-haspopup="true"><?= ic('grid', 18) ?> Tüm kategoriler</button>
            <div class="mega">
                <?php foreach ($menu as $c): ?>
                    <div><h4><a href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>"><?= e($c['name']) ?></a></h4>
                        <?php if ($c['kids']): ?><ul><?php foreach ($c['kids'] as $k): ?><li><a href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($k)) ?>"><?= e($k['name']) ?></a></li><?php endforeach; ?></ul><?php endif; ?></div>
                <?php endforeach; ?>
                <div><h4><a href="<?= e(url('/markalar')) ?>">Markalar</a></h4><ul><?php if (app()->container->has('compat')): ?><li><a href="<?= e(url('/yedek-parca')) ?>">Markaya göre yedek parça</a></li><?php endif; ?><li><a href="<?= e(url('/markalar')) ?>">Tüm markalar</a></li><li><a href="<?= e(url('/urunler')) ?>">Tüm ürünler</a></li></ul></div>
            </div>
        </div>
        <div class="nav-links">
            <?php foreach (array_slice($menu, 0, 6) as $c): ?><a href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
        </div>
        <div class="nav-cta">
            <a class="pill pill-sky" href="<?= e(url('/robotunu-sat')) ?>"><?= ic('recycle', 18) ?> Robotunu sat</a>
            <?php if ($store->hasDeals()): ?><a class="pill pill-sale" href="<?= e(url('/kampanyalar')) ?>"><?= ic('tag', 18) ?> Kampanyalar</a><?php endif; ?>
        </div>
    </div>
</nav>

<main id="icerik">
    <?php if ($flash): ?><div class="container"><?php foreach ($flash as $f): ?><div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?></div><?php endif; ?>
    <?= $content ?>
</main>

<footer class="ftr">
    <div class="container ftr-top">
        <div class="about">
            <img src="<?= e(asset('themes/supurgeci/assets/img/logo-light.svg')) ?>" alt="<?= e($siteName) ?>" width="244" height="52">
            <p><?= e(setting('store.footer_text', 'Robot süpürge, dikey süpürge, yedek parça ve ikinci el robotlar. Doğru parçayı bulmanıza yardım ediyoruz; uymazsa ücretsiz değiştiriyoruz.')) ?></p>
            <div class="socials">
                <?php foreach (['store.instagram' => 'insta', 'store.facebook' => 'fb', 'store.youtube' => 'yt'] as $k => $icon): if ($link = setting($k)): ?>
                    <a href="<?= e($link) ?>" target="_blank" rel="noopener" aria-label="<?= e($icon) ?>"><?= ic($icon, 19) ?></a>
                <?php endif; endforeach; ?>
            </div>
        </div>
        <div><h4>Alışveriş</h4><ul>
            <?php foreach (array_slice($menu, 0, 5) as $c): ?><li><a href="<?= e(\Sp\Modules\Catalog\Catalog::categoryUrl($c)) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?>
            <?php if ($store->hasDeals()): ?><li><a href="<?= e(url('/kampanyalar')) ?>">Kampanyalar</a></li><?php endif; ?></ul></div>
        <?php $fp = $store->footerPages(); ?>
        <div><h4>Kurumsal</h4><ul><?php foreach ($fp['kurumsal'] ?? [] as $pg): ?><li><a href="<?= e(url('/sayfa/' . $pg['slug'])) ?>"><?= e($pg['title']) ?></a></li><?php endforeach; ?>
            <li><a href="<?= e(url('/robotunu-sat')) ?>">Robotunu sat</a></li></ul></div>
        <div><h4>Yardım</h4><ul><?php foreach ($fp['yardim'] ?? [] as $pg): ?><li><a href="<?= e(url('/sayfa/' . $pg['slug'])) ?>"><?= e($pg['title']) ?></a></li><?php endforeach; ?>
            <li><a href="<?= e(url('/sss')) ?>">Sık sorulan sorular</a></li><li><a href="<?= e(url('/siparis-takip')) ?>">Sipariş takibi</a></li></ul></div>
        <div class="contact"><h4>İletişim</h4>
            <?php if ($v = setting('site.phone')): ?><div><?= ic('phone', 18) ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $v)) ?>"><?= e($v) ?></a></div><?php endif; ?>
            <?php if ($wa): ?><div><?= ic('wa', 18) ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp destek hattı</a></div><?php endif; ?>
            <?php if ($v = setting('site.email')): ?><div><?= ic('mail', 18) ?><a href="mailto:<?= e($v) ?>"><?= e($v) ?></a></div><?php endif; ?>
            <?php if ($v = setting('site.address')): ?><div><?= ic('pin', 18) ?><span><?= nl2br(e($v)) ?></span></div><?php endif; ?>
        </div>
    </div>
    <div class="container ftr-bottom">
        <span>© <?= date('Y') ?> <?= e(setting('site.company', $siteName)) ?>. Tüm hakları saklıdır.<?php if ($v = setting('site.mersis')): ?> · MERSİS: <?= e($v) ?><?php endif; ?></span>
        <div class="ftr-trust">
            <span class="ssl-badge" title="Bu sitedeki bağlantılar SSL ile şifrelenir"><?= ic('lock', 16) ?> 256 bit SSL ile güvenli alışveriş</span>
            <div class="pay-logos" aria-label="Ödeme yöntemleri"><span>VISA</span><span>Mastercard</span><span>TROY</span><span>3D Secure</span></div>
            <?php if ($etbis = \Sp\Modules\Storefront\Storefront::etbis(setting('store.etbis'))): ?>
                <a class="etbis" href="<?= e($etbis['url']) ?>" target="_blank" rel="noopener" title="ETBİS'e kayıtlıdır">
                    <?php if ($etbis['img'] !== ''): ?><img src="<?= e($etbis['img']) ?>" alt="ETBİS'e kayıtlıdır" width="70" height="84" loading="lazy"><?php else: ?><?= ic('shield', 16) ?> ETBİS'e kayıtlıdır<?php endif; ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
</footer>

<?php if ($wa): ?><a class="wa-float" href="<?= e($wa) ?>" target="_blank" rel="noopener" aria-label="WhatsApp ile yaz"><?= ic('wa', 26) ?><span>WhatsApp destek</span></a><?php endif; ?>
<script src="<?= e(asset('themes/supurgeci/assets/js/store.js')) ?>" defer></script>
<?= $this->section('scripts') ?>
<?= implode('', (array) app()->events()->filter('storefront.body_end', [], ['path' => (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)])) ?>
</body>
</html>
