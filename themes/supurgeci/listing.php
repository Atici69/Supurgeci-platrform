<?php
/**
 * Kategori / marka / arama / tüm ürünler listesi.
 * @var \Sp\Modules\Storefront\Storefront $store @var array $rows @var int $total @var int $page @var int $pages
 * @var string $heading @var array $brandFacet @var array $selectedBrands @var string $sort @var array $query
 */
require_once __DIR__ . '/icons.php';
use Sp\Modules\Catalog\Catalog;

$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical, 'noindex' => $noindex ?? false, 'query' => $query]);
$q = fn(string $k) => is_scalar($query[$k] ?? null) ? (string) $query[$k] : '';
$sorts = ['onerilen' => 'Önerilen', 'cok-satan' => 'Çok satanlar', 'yeni' => 'En yeniler', 'ucuz' => 'Fiyat: artan', 'pahali' => 'Fiyat: azalan'];
$pageUrl = function (int $n) use ($query) {
    $qq = $query;
    $qq['sayfa'] = $n;
    if ($n === 1) {
        unset($qq['sayfa']);
    }
    return '?' . http_build_query($qq);
};
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => $breadcrumbs]) ?>
    <?php if (!empty($finder) && app()->container->has('compat')): ?><div class="finder-wrap" style="margin:0 0 22px"><?= $this->insert('partials/partfinder', ['store' => $store, 'selected' => $finder_selected ?? null]) ?></div><?php endif; ?>
    <div class="listing">
        <form class="filters" id="filters" method="get">
            <?php if ($q('q') !== ''): ?><input type="hidden" name="q" value="<?= e($q('q')) ?>"><?php endif; ?>
            <?php if ($q('bolum') !== ''): ?><input type="hidden" name="bolum" value="<?= e($q('bolum')) ?>"><?php endif; ?>
            <div style="display:flex;justify-content:space-between;align-items:center"><h3>Filtrele</h3><button class="btn btn-ghost filter-toggle" type="button" data-open="#filters" aria-label="Kapat"><?= ic('close') ?></button></div>
            <?php if ($brandFacet && empty($brand)): ?>
                <section><h3>Marka</h3>
                    <?php foreach ($brandFacet as $b): ?><label><input type="checkbox" name="marka[]" value="<?= (int) $b['id'] ?>" <?= in_array((int) $b['id'], $selectedBrands, true) ? 'checked' : '' ?>> <?= e($b['name']) ?></label><?php endforeach; ?>
                </section>
            <?php endif; ?>
            <section><h3>Fiyat (TL)</h3>
                <div class="range"><input name="min" value="<?= e($q('min')) ?>" placeholder="En az" inputmode="numeric" aria-label="En az fiyat"><input name="max" value="<?= e($q('max')) ?>" placeholder="En çok" inputmode="numeric" aria-label="En çok fiyat"></div>
            </section>
            <section><h3>Durum</h3>
                <label><input type="checkbox" name="stok" value="1" <?= $q('stok') === '1' ? 'checked' : '' ?>> Yalnızca stoktakiler</label>
                <?php if (empty($intro)): /* ikinci el sayfasında kondisyon zaten sabit */ ?>
                    <?php foreach (Catalog::CONDITIONS as $k => $l): ?><label><input type="radio" name="kondisyon" value="<?= e($k) ?>" <?= $q('kondisyon') === $k ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?>
                    <label><input type="radio" name="kondisyon" value="" <?= $q('kondisyon') === '' ? 'checked' : '' ?>> Hepsi</label>
                <?php endif; ?>
            </section>
            <input type="hidden" name="sirala" value="<?= e($sort) ?>">
            <button class="btn btn-primary btn-block" type="submit">Uygula</button>
            <?php $keep = array_filter(['q' => $q('q'), 'bolum' => $q('bolum')], fn($v) => $v !== ''); ?>
            <?php if (array_diff_key($query, ['q' => 1, 'bolum' => 1])): ?><a class="btn btn-ghost btn-block" href="?<?= e(http_build_query($keep)) ?>">Filtreleri temizle</a><?php endif; ?>
        </form>

        <div>
            <div class="list-head">
                <div><h1><?= e($heading) ?></h1><span class="count"><?= number_format($total, 0, ',', '.') ?> ürün</span></div>
                <div style="display:flex;gap:8px">
                    <button class="btn btn-light filter-toggle" type="button" data-open="#filters"><?= ic('filter', 18) ?> Filtrele</button>
                    <form method="get" id="sort-form">
                        <?php foreach ($query as $k => $v): if ($k === 'sirala' || $k === 'sayfa') continue; foreach ((array) $v as $vv): ?>
                            <input type="hidden" name="<?= e(is_array($v) ? $k . '[]' : $k) ?>" value="<?= e((string) $vv) ?>">
                        <?php endforeach; endforeach; ?>
                        <label class="sr-only" for="sirala">Sırala</label>
                        <select id="sirala" name="sirala" onchange="this.form.submit()">
                            <?php foreach ($sorts as $k => $l): ?><option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select>
                    </form>
                </div>
            </div>
            <?php if (!empty($intro)): ?><p class="muted" style="margin-top:-6px"><?= e($intro) ?> <?php if (str_contains($intro, 'teklif')): ?><a href="<?= e(url('/robotunu-sat')) ?>" style="color:var(--action);font-weight:600">Teklif al →</a><?php endif; ?></p><?php endif; ?>
            <?php if (!empty($lead)): ?><p class="muted" style="margin-top:-6px"><?= e($lead) ?></p><?php endif; ?>
            <?php if (!empty($chips)): ?>
                <div class="subcats chips"><?php foreach ($chips as $ch): ?><a href="<?= e($ch['url']) ?>" class="<?= $ch['active'] ? 'is-on' : '' ?>" <?= $ch['active'] ? 'aria-current="page"' : '' ?>><?= e($ch['label']) ?></a><?php endforeach; ?></div>
            <?php endif; ?>
            <?php if (!empty($subcategories)): ?>
                <?php
                // "Arçelik Robot Süpürge Yedek Parçaları" → "Arçelik" (üst kategorinin adı tekrar yazılmaz)
                $short = function (array $sc) use ($heading): string {
                    $n = (string) $sc['name'];
                    $s = trim((string) preg_replace('/\s*' . preg_quote((string) $heading, '/') . '\s*/iu', ' ', $n));
                    return mb_strlen($s) >= 2 ? $s : $n;
                };
                $firstSubs = array_slice($subcategories, 0, 12);
                $moreSubs = array_slice($subcategories, 12);
                ?>
                <div class="subcats"><?php foreach ($firstSubs as $sc): ?><a href="<?= e(Catalog::categoryUrl($sc)) ?>" title="<?= e($sc['name']) ?>"><?= e($short($sc)) ?></a><?php endforeach; ?></div>
                <?php if ($moreSubs): ?>
                    <details class="subcats-more"><summary><?= count($moreSubs) ?> kategori daha</summary>
                        <div class="subcats"><?php foreach ($moreSubs as $sc): ?><a href="<?= e(Catalog::categoryUrl($sc)) ?>" title="<?= e($sc['name']) ?>"><?= e($short($sc)) ?></a><?php endforeach; ?></div>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($brand_links)): /* cihaz kökünde markalar: her marka kendi sayfasında Robot / Dikey / Yedek Parça başlıklarıyla */ ?>
                <?php $firstBrands = array_slice($brand_links, 0, 10); $moreBrands = array_slice($brand_links, 10); ?>
                <div class="subcats brand-links" aria-label="Markalar"><span class="subcats-label">Markalar:</span><?php foreach ($firstBrands as $bl): ?><a href="<?= e($bl['url']) ?>"><?= e($bl['label']) ?></a><?php endforeach; ?></div>
                <?php if ($moreBrands): ?>
                    <details class="subcats-more"><summary><?= count($moreBrands) ?> marka daha</summary>
                        <div class="subcats"><?php foreach ($moreBrands as $bl): ?><a href="<?= e($bl['url']) ?>"><?= e($bl['label']) ?></a><?php endforeach; ?></div>
                    </details>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($rows): ?>
                <div class="grid cols-4"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
                <?php if ($pages > 1): ?>
                    <nav class="pager" aria-label="Sayfalar">
                        <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>" rel="prev">‹</a><?php endif; ?>
                        <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
                            <?php if ($i === $page): ?><span class="is-on"><?= $i ?></span><?php else: ?><a href="<?= e($pageUrl($i)) ?>"><?= $i ?></a><?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>" rel="next">›</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <?php $hasFilter = (bool) array_filter(array_intersect_key($query, array_flip(['marka', 'min', 'max', 'stok', 'kondisyon'])), fn($v) => $v !== '' && $v !== []); ?>
                <div class="empty">
                    <?php if ($q('q') !== ''): ?>
                    <p><strong>"<?= e($q('q')) ?>" için ürün bulamadık.</strong></p>
                    <p>Başka bir kelimeyle ya da yalnızca model adıyla dene (ör. S7, V11). Robotunun modelini WhatsApp'tan yazarsan doğru parçayı biz bulalım.</p>
                    <?php elseif ($hasFilter): ?>
                    <p><strong>Seçtiğin filtrelere uyan ürün yok.</strong></p>
                    <p>Filtreleri azaltmayı dene ya da robotunun modelini WhatsApp'tan bize yaz, doğru ürünü bulalım.</p>
                    <?php else: ?>
                    <p><strong>Bu bölümde şu an satışta ürün yok.</strong></p>
                    <p>Yeni ürünler eklendiğinde burada görünecek. Aradığın bir ürün varsa WhatsApp'tan yaz, bulup haber verelim.</p>
                    <?php endif; ?>
                    <?php if ($wa = $store->whatsappLink('Merhaba, şu ürünü arıyorum: ' . $q('q'))): ?><a class="btn btn-wa" href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= ic('wa', 18) ?> WhatsApp'tan sor</a><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($bottom_text) && $page === 1): ?><div class="seo-text"><?= clean_html((string) $bottom_text) ?></div><?php endif; ?>
        </div>
    </div>
</div>
