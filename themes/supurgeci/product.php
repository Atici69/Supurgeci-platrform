<?php
/**
 * Ürün detay sayfası.
 * @var array $p @var array $related @var \Sp\Modules\Storefront\Storefront $store
 */
require_once __DIR__ . '/icons.php';
use Sp\Modules\Catalog\Catalog;

$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical, 'og_image' => $og_image, 'p' => $p, 'keywords' => $keywords ?? []]);
$disc = Catalog::discountPercent($p);
$inStock = Catalog::inStock($p);
$compare = Catalog::comparePrice($p);
$free = $store->freeShippingLimit();
$wa = $store->whatsappLink('Merhaba, bu ürün hakkında bilgi almak istiyorum: ' . $p['name'] . ' (' . $p['sku'] . ') ' . Catalog::productUrl($p));
$exchangeDays = setting_int('store.exchange_days', 14, 1);
$desc = $desc ?? null;                       // ürün açıklaması şablonu (kapalıysa null)
$kind = $desc['kind'] ?? '';
$isStickPart = $kind === \Sp\Modules\Catalog\ProductDescription::DIKEY_PART;
$variants = array_values(array_filter($p['variants'], fn($v) => $v['active']));
$variantJson = array_map(fn($v) => ['id' => (int) $v['id'], 'options' => $v['options'], 'in_stock' => Catalog::inStock($p, $v),
    'price_text' => money(Catalog::price($p, $v)), 'old_text' => Catalog::comparePrice($p, $v) ? money(Catalog::comparePrice($p, $v)) : ''], $variants);
$ld = [
    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['sku'],
    'description' => mb_substr(trim(strip_tags((string) ($p['short_description'] ?: ($desc['summary'] ?? '') ?: $p['description']))) ?: $description, 0, 500), 'url' => Catalog::productUrl($p), 'mpn' => $p['sku'],
    'image' => array_map(fn($i) => $store->img($i['path'], 'large'), array_slice($p['images'], 0, 5)),
    'offers' => ['@type' => 'Offer', 'url' => Catalog::productUrl($p), 'priceCurrency' => 'TRY', 'price' => number_format((float) $p['price'], 2, '.', ''),
        'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'priceValidUntil' => date('Y-12-31', strtotime('+1 year')),
        'seller' => ['@type' => 'Organization', 'name' => setting('site.name', 'Süpürgeci')],
        'hasMerchantReturnPolicy' => ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => 'TR', 'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => $exchangeDays, 'returnMethod' => 'https://schema.org/ReturnByMail'],
        'itemCondition' => ['new' => 'https://schema.org/NewCondition', 'used' => 'https://schema.org/UsedCondition', 'refurbished' => 'https://schema.org/RefurbishedCondition'][$p['item_condition']] ?? 'https://schema.org/NewCondition'],
];
if ($p['barcode']) {
    $ld['gtin'] = $p['barcode'];
}
$ld['brand'] = ['@type' => 'Brand', 'name' => $p['brand_name'] ?: setting('site.name', 'Süpürgeci')];
if (!empty($category_name)) {
    $ld['category'] = $category_name;
}
$ld = (array) app()->events()->filter('storefront.product_ld', $ld, ['product' => $p]);
$extraTabs = (array) app()->events()->filter('storefront.product_tabs', [], ['product' => $p]);
?>
<?php $this->start('head') ?><script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script><?php $this->stop() ?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => $breadcrumbs]) ?>
    <div class="pd">
        <div class="gallery">
            <?php if ($p['images']): $first = $p['images'][0]; ?>
                <div class="g-main" title="Yakınlaştırmak için tıklayın">
                    <img src="<?= e($store->productImg($first['path'], 'large')) ?>" alt="<?= e($first['alt'] ?: $p['name']) ?>" width="800" height="800" fetchpriority="high">
                </div>
                <?php if (count($p['images']) > 1): ?>
                    <div class="g-thumbs">
                        <?php foreach ($p['images'] as $i => $img): ?>
                            <button type="button" class="<?= $i ? '' : 'is-on' ?>" data-large="<?= e($store->productImg($img['path'], 'large')) ?>" aria-label="<?= $i + 1 ?>. fotoğraf"><img src="<?= e($store->img($img['path'], 'thumb')) ?>" alt="" loading="lazy"></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="g-main"><span class="noimg-p">Bu ürünün fotoğrafı hazırlanıyor.<br>Görmek istersen WhatsApp'tan isteyebilirsin.</span></div>
            <?php endif; ?>
        </div>

        <div class="pd-info">
            <?php if ($p['brand_name']): ?><a class="card-brand" href="<?= e(url('/marka/' . $p['brand_slug'])) ?>"><?= e($p['brand_name']) ?></a><?php endif; ?>
            <h1><?= e($p['name']) ?></h1>
            <div class="pd-meta">
                <span>Stok kodu: <b><?= e($p['sku']) ?></b></span>
                <?php if ($p['model']): ?><span>Model: <b><?= e($p['model']) ?></b></span><?php endif; ?>
                <span>Durum: <b><?= e(Catalog::CONDITIONS[$p['item_condition']] ?? 'Sıfır') ?></b></span>
                <?php if ((int) $p['warranty_months'] > 0): ?><span>Garanti: <b><?= (int) $p['warranty_months'] ?> ay</b></span><?php endif; ?>
            </div>
            <?php if ($p['short_description']): ?><p class="muted" style="margin:14px 0 0"><?= e($p['short_description']) ?></p><?php endif; ?>

            <div class="pd-price <?= $disc ? 'sale' : '' ?>">
                <div class="row">
                    <b data-price><?= e(money($p['price'])) ?></b>
                    <s data-old><?= $compare ? e(money($compare)) : '' ?></s>
                    <?php if ($disc >= 3): ?><span class="badge b-sale">%<?= $disc ?> indirim</span><?php endif; ?>
                </div>
                <div class="vat">KDV dahil<?= $free > 0 && (float) $p['price'] >= $free ? ' · Kargo bedava' : ($free > 0 ? ' · ' . e(number_format($free, 0, ',', '.')) . ' TL üzeri kargo bedava' : '') ?></div>
                <span data-stock class="stock <?= $inStock ? ($store->lowStockLimit() > 0 && $p['track_stock'] && (int) $p['stock'] <= $store->lowStockLimit() && !$p['allow_backorder'] ? 'low' : 'in') : 'out' ?>">
                    <?= $inStock ? ($p['track_stock'] && (int) $p['stock'] <= 3 && !$p['allow_backorder'] ? 'Son ' . (int) $p['stock'] . ' ürün' : 'Stokta') : 'Tükendi' ?>
                </span>
                <?php if ($inStock && ($d = setting('store.dispatch_text'))): ?><span class="muted" style="margin-left:12px;font-size:13.5px"><?= ic('truck', 16) ?> <?= e($d) ?></span><?php endif; ?>
            </div>

            <?php $formFields = (array) app()->events()->filter('storefront.product_form_fields', [], ['product' => $p]); ?>
            <form method="post" action="<?= e(url('/sepet/ekle')) ?>" id="buy-form" <?= $formFields ? 'enctype="multipart/form-data"' : '' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <input type="hidden" name="variant_id" value="">
                <?php foreach ($p['options'] as $o): if (!$o['values']) continue; ?>
                    <div class="opt" data-name="<?= e($o['name']) ?>">
                        <h4><?= e($o['name']) ?></h4>
                        <div class="opt-values">
                            <?php foreach ($o['values'] as $i => $val): ?>
                                <label><input type="radio" name="opt[<?= e($o['name']) ?>]" value="<?= e($val) ?>" <?= $i === 0 ? 'checked' : '' ?>><span><?= e($val) ?></span></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if ($variants): ?><script type="application/json" id="variant-data"><?= json_encode($variantJson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>

                <?= implode('', $formFields) ?>
                <div class="buy">
                    <div class="qty"><button type="button" data-step="-" aria-label="Azalt">−</button><input name="qty" value="1" inputmode="numeric" aria-label="Adet"><button type="button" data-step="+" aria-label="Artır">+</button></div>
                    <button class="btn btn-primary btn-lg" type="submit" <?= $inStock ? '' : 'disabled' ?>><?= ic('cart', 20) ?> Sepete ekle</button>
                </div>
                <div class="buy-2">
                    <button class="btn btn-navy" type="submit" name="buy_now" value="1" <?= $inStock ? '' : 'disabled' ?>>Hemen al</button>
                    <?php if ($wa): ?><a class="btn btn-wa" href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= ic('wa', 18) ?> WhatsApp'tan sor</a><?php endif; ?>
                    <button class="btn btn-light" type="button" data-fav="<?= (int) $p['id'] ?>"><?= ic('heart', 18) ?> <span>Favorilere ekle</span></button>
                </div>
            </form>
            <?php foreach ((array) app()->events()->filter('storefront.product_after_buy', [], ['product' => $p, 'in_stock' => $inStock]) as $block): ?><?= $block ?><?php endforeach; ?>

            <?php if (app()->container->has('compat') && ($fits = app()->container->get('compat')->modelsForProduct((int) $p['id']))): ?>
                <div class="fits">
                    <h4><?= ic('check', 18) ?> Uyumlu modeller</h4>
                    <div class="subcats chips"><?php foreach (array_slice($fits, 0, 24) as $f): ?><a href="<?= e(url('/yedek-parca/' . $f['brand_slug'] . '/' . $f['slug'])) ?>"><?= e($f['brand_name'] . ' ' . $f['name']) ?></a><?php endforeach; ?><?php if (count($fits) > 24): ?><span class="muted small">+<?= count($fits) - 24 ?> model</span><?php endif; ?></div>
                    <p class="muted small"><?= $isStickPart ? 'Süpürgenin' : 'Robotunun' ?> modeli listede yoksa WhatsApp'tan sor, birlikte kontrol edelim.</p>
                </div>
            <?php endif; ?>
            <div class="assure">
                <div><span class="ti"><?= ic('swap', 20) ?></span><span><strong>Uymazsa ücretsiz değişim</strong><?= $isStickPart ? 'Süpürgene' : 'Robotuna' ?> uymazsa değiştiriyoruz</span></div>
                <div><span class="ti"><?= ic('truck', 20) ?></span><span><strong><?= $free > 0 ? e(number_format($free, 0, ',', '.')) . ' TL üzeri kargo bedava' : 'Hızlı kargo' ?></strong>Kargo takip numarası e-postanda</span></div>
                <div><span class="ti"><?= ic('shield', 20) ?></span><span><strong><?= (int) $p['warranty_months'] > 0 ? (int) $p['warranty_months'] . ' ay garanti' : 'Faturalı ürün' ?></strong>Faturalı ve belgeli</span></div>
                <div><span class="ti"><?= ic('lock', 20) ?></span><span><strong>Güvenli ödeme</strong><?= $exchangeDays ?> gün içinde iade hakkı</span></div>
            </div>
        </div>
    </div>

    <section class="pd-tabs" data-tabs>
        <nav role="tablist">
            <button type="button" class="is-active" data-tab="t-desc" role="tab">Ürün açıklaması</button>
            <?php if (!$desc): ?>
                <?php if ($p['specs']): ?><button type="button" data-tab="t-specs" role="tab">Teknik özellikler</button><?php endif; ?>
                <button type="button" data-tab="t-ship" role="tab">Kargo ve iade</button>
            <?php endif; ?>
            <?php foreach ($extraTabs as $tab): ?><button type="button" data-tab="<?= e($tab['id']) ?>" role="tab"><?= e($tab['label']) ?></button><?php endforeach; ?>
        </nav>
        <div class="tab-panel is-active" id="t-desc" role="tabpanel">
            <?php if ($desc): ?>
                <?= $this->insert('partials/product-description', ['desc' => $desc]) ?>
            <?php else: ?>
                <?= trim(strip_tags((string) $p['description'])) !== '' ? clean_html((string) $p['description']) : '<p class="muted">Bu ürün için ayrıntılı açıklama hazırlanıyor. Sorunuzu WhatsApp hattımıza yazabilirsiniz.</p>' ?>
            <?php endif; ?>
        </div>
        <?php if (!$desc && $p['specs']): ?>
            <div class="tab-panel" id="t-specs" role="tabpanel">
                <table class="specs"><tbody><?php foreach ($p['specs'] as $s): ?><tr><th><?= e($s['k']) ?></th><td><?= e($s['v']) ?></td></tr><?php endforeach; ?></tbody></table>
            </div>
        <?php endif; ?>
        <?php if (!$desc): ?>
        <div class="tab-panel" id="t-ship" role="tabpanel">
            <p><strong>Kargo:</strong> <?= $free > 0 ? e(money($free)) . ' ve üzeri siparişlerde kargo ücretsizdir.' : 'Kargo ücreti sepette gösterilir.' ?> <?= e(setting('store.dispatch_text')) ?></p>
            <p><strong>Uymazsa ücretsiz değişim:</strong> Aldığınız parça robotunuza uymazsa, kullanılmamış olarak geri gönderin; doğru parçayı ek ücret almadan gönderelim.</p>
            <p><strong>İade:</strong> Teslimattan itibaren <?= $exchangeDays ?> gün içinde iade talebi oluşturabilirsiniz. Ayrıntılar: <a href="<?= e(url('/sayfa/iade-ve-degisim')) ?>" style="color:var(--action)">İade ve değişim</a>.</p>
        </div>
        <?php endif; ?>
        <?php foreach ($extraTabs as $tab): ?><div class="tab-panel" id="<?= e($tab['id']) ?>" role="tabpanel"><?= $tab['html'] ?></div><?php endforeach; ?>
    </section>

    <?php if ($related): ?>
        <section class="section">
            <div class="section-head"><h2>Benzer ürünler</h2></div>
            <div class="grid"><?php foreach (array_slice($related, 0, 5) as $r): ?><?= $this->insert('partials/product-card', ['p' => $r, 'store' => $store]) ?><?php endforeach; ?></div>
        </section>
    <?php endif; ?>
</div>
<div class="sticky-buy">
    <div><b data-price><?= e(money($p['price'])) ?></b></div>
    <button class="btn btn-primary" type="submit" form="buy-form" <?= $inStock ? '' : 'disabled' ?>><?= ic('cart', 18) ?> Sepete ekle</button>
</div>
