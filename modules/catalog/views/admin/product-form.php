<?php
/** @var array|null $p @var array $categories @var array $brands @var \Sp\Modules\Media\MediaService $media @var array $conditions */
$v = fn(string $k, string $d = '') => (string) ($p[$k] ?? old($k, $d));
$num = fn(string $k) => isset($p[$k]) && (float) $p[$k] != 0 ? number_format((float) $p[$k], 2, ',', '') : old($k);
$action = $p ? '/yonetim/urunler/' . $p['id'] : '/yonetim/urunler/yeni';
$specs = $p['specs'] ?? [];
for ($i = 0; $i < 4; $i++) { $specs[] = ['k' => '', 'v' => '']; }
$options = $p['options'] ?? [];
while (count($options) < 2) { $options[] = ['name' => '', 'values' => []]; }
?>
<?php if ($p): ?>
<div class="toolbar">
    <a class="btn" href="<?= e(\Sp\Modules\Catalog\Catalog::productUrl($p)) ?>" target="_blank" rel="noopener">Vitrinde gör ↗</a>
    <form method="post" action="<?= e(url($action . '/kopyala')) ?>"><?= csrf_field() ?><button class="btn">Kopyala</button></form>
    <form method="post" action="<?= e(url($action . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="Ürün silinsin mi? Eski adresi ürün listesine yönlendirilir.">Sil</button></form>
    <span class="muted small">Son güncelleme: <?= e(ago($p['updated_at'])) ?> · <?= (int) $p['views'] ?> görüntülenme · <?= (int) $p['sold_count'] ?> satış</span>
</div>
<?php endif; ?>

<form class="form product-form" method="post" action="<?= e(url($action)) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="layout-2">
        <div>
            <section class="card">
                <h2>Genel bilgiler</h2>
                <label>Ürün adı<input id="p-name" name="name" value="<?= e($v('name')) ?>" required maxlength="255"></label>
                <div class="grid-2">
                    <label>Stok kodu (SKU)<input name="sku" value="<?= e($v('sku')) ?>" maxlength="80" placeholder="Boş bırakılırsa otomatik"></label>
                    <label>Barkod (GTIN)<input name="barcode" value="<?= e($v('barcode')) ?>" maxlength="60"></label>
                    <label>Model<input name="model" value="<?= e($v('model')) ?>" maxlength="120"></label>
                    <label>Adres (slug)<input name="slug" value="<?= e($v('slug')) ?>" data-slug-from="#p-name" maxlength="255"></label>
                </div>
                <label>Kısa açıklama<textarea name="short_description" rows="2" maxlength="500"><?= e($v('short_description')) ?></textarea></label>
                <label>Açıklama (HTML: p, ul, li, strong, h3, table…)<textarea name="description" rows="10"><?= e($v('description')) ?></textarea></label>
            </section>

            <section class="card" id="gorseller">
                <h2>Ürün fotoğrafları</h2>
                <?php if (!empty($p['images'])): ?>
                    <div class="image-strip">
                        <?php foreach ($p['images'] as $i => $img): ?>
                            <figure>
                                <img src="<?= e($media->url($img['path'], 'thumb')) ?>" alt="<?= e($img['alt']) ?>">
                                <figcaption><input name="order[<?= (int) $img['id'] ?>]" value="<?= (int) $img['sort'] ?>" size="2" title="Sıra" form="sort-images"><?= $i === 0 ? ' <span class="badge badge-info">Kapak</span>' : '' ?>
                                    <button class="btn btn-small btn-danger" form="rm-<?= (int) $img['id'] ?>" data-confirm="Görsel üründen kaldırılsın mı?">Kaldır</button></figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                    <button class="btn btn-small" form="sort-images">Sırayı kaydet</button>
                <?php else: ?>
                    <p class="alert alert-warning small">Bu ürünün fotoğrafı yok. Vitrinde sahte görsel gösterilmez; gerçek ürün fotoğrafı ekleyin.</p>
                <?php endif; ?>
                <label>Fotoğraf ekle (birden fazla seçilebilir)<input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
                <p class="help">En iyi sonuç için en az 1200×1200 piksel, beyaz/açık arka planlı, tutarlı oranlı ürün fotoğrafları kullanın.</p>
            </section>

            <section class="card">
                <h2>Teknik özellikler</h2>
                <div class="spec-rows">
                    <?php foreach ($specs as $i => $s): ?>
                        <div class="grid-2"><input name="specs[<?= $i ?>][k]" value="<?= e($s['k']) ?>" placeholder="Özellik (ör. Emiş gücü)"><input name="specs[<?= $i ?>][v]" value="<?= e($s['v']) ?>" placeholder="Değer (ör. 4000 Pa)"></div>
                    <?php endforeach; ?>
                </div>
                <p class="help">Boş satırlar kaydedilmez. Daha fazla satır için kaydedip tekrar açın.</p>
            </section>

            <section class="card">
                <h2>Seçenekler ve varyantlar</h2>
                <p class="help">Ör. Renk: Siyah, Beyaz. Seçenekleri yazıp "Varyantları oluştur" ile tüm birleşimleri üretin; her varyantın kendi stok kodu, fiyatı ve stoğu olur.</p>
                <?php foreach ($options as $i => $o): ?>
                    <div class="grid-2"><input name="options[<?= $i ?>][name]" value="<?= e($o['name']) ?>" placeholder="Seçenek adı (Renk)"><input name="options[<?= $i ?>][values]" value="<?= e(implode(', ', $o['values'])) ?>" placeholder="Değerler, virgülle (Siyah, Beyaz)"></div>
                <?php endforeach; ?>
                <button class="btn" name="generate_variants" value="1">Varyantları oluştur</button>
                <?php if (!empty($p['variants'])): ?>
                    <div class="table-wrap"><table class="table">
                        <thead><tr><th>Varyant</th><th>Stok kodu</th><th>Fiyat (boş = ürün)</th><th>Stok</th><th>Açık</th></tr></thead>
                        <tbody>
                        <?php foreach ($p['variants'] as $i => $var): ?>
                            <tr><td><?= e($var['title']) ?><input type="hidden" name="variants[<?= $i ?>][id]" value="<?= (int) $var['id'] ?>"><input type="hidden" name="variants[<?= $i ?>][options]" value="<?= e(json_encode($var['options'], JSON_UNESCAPED_UNICODE)) ?>"></td>
                                <td><input name="variants[<?= $i ?>][sku]" value="<?= e($var['sku']) ?>"></td>
                                <td><input name="variants[<?= $i ?>][price]" value="<?= (float) $var['price'] > 0 ? e(number_format((float) $var['price'], 2, ',', '')) : '' ?>"></td>
                                <td><input name="variants[<?= $i ?>][stock]" value="<?= (int) $var['stock'] ?>" size="5"></td>
                                <td><input type="checkbox" name="variants[<?= $i ?>][active]" value="1" <?= $var['active'] ? 'checked' : '' ?>></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <p class="help">Varyant varsa ürün stoğu, açık varyantların stok toplamıdır.</p>
                <?php endif; ?>
            </section>

            <section class="card">
                <h2>Arama motoru (SEO)</h2>
                <label>Sayfa başlığı<input name="seo_title" value="<?= e($v('seo_title')) ?>" maxlength="190" placeholder="Boşsa ürün adı kullanılır"></label>
                <label>Açıklama<textarea name="seo_description" rows="2" maxlength="320" placeholder="Boşsa kısa açıklama kullanılır"><?= e($v('seo_description')) ?></textarea></label>
            </section>
        </div>

        <aside>
            <section class="card">
                <h2>Yayın</h2>
                <label class="check"><input type="checkbox" name="active" value="1" <?= ($p ? $p['active'] : 1) ? 'checked' : '' ?>> Mağazada yayında</label>
                <label class="check"><input type="checkbox" name="featured" value="1" <?= !empty($p['featured']) ? 'checked' : '' ?>> Ana sayfada öne çıkar</label>
                <label>Sıra<input name="sort" value="<?= e($v('sort', '0')) ?>"></label>
                <button class="btn btn-primary btn-block">Kaydet</button>
            </section>
            <section class="card">
                <h2>Fiyat</h2>
                <label>Satış fiyatı (KDV dahil, TL)<input name="price" value="<?= e($num('price')) ?>" required inputmode="decimal"></label>
                <label>Üstü çizili fiyat<input name="compare_price" value="<?= e($num('compare_price')) ?>" inputmode="decimal" placeholder="İndirim yoksa boş"></label>
                <label>Alış fiyatı<input name="cost" value="<?= e($num('cost')) ?>" inputmode="decimal"></label>
                <label>KDV<select name="vat_rate"><?php foreach ([20, 10, 1, 0] as $vat): ?><option value="<?= $vat ?>" <?= (int) $v('vat_rate', '20') === $vat ? 'selected' : '' ?>>%<?= $vat ?></option><?php endforeach; ?></select></label>
                <label class="check"><input type="checkbox" name="price_locked" value="1" <?= !empty($p['price_locked']) ? 'checked' : '' ?>> Fiyatı kilitle (XML/toplu güncelleme değiştirmesin)</label>
            </section>
            <section class="card">
                <h2>Stok ve kargo</h2>
                <label>Stok adedi<input name="stock" value="<?= e($v('stock', '0')) ?>" inputmode="numeric"></label>
                <label class="check"><input type="checkbox" name="track_stock" value="1" <?= ($p ? $p['track_stock'] : 1) ? 'checked' : '' ?>> Stok takibi yap</label>
                <label class="check"><input type="checkbox" name="allow_backorder" value="1" <?= !empty($p['allow_backorder']) ? 'checked' : '' ?>> Stok bitince ön siparişe izin ver</label>
                <div class="grid-2"><label>Ağırlık (kg)<input name="weight" value="<?= e($num('weight')) ?>"></label><label>Desi<input name="desi" value="<?= e($num('desi')) ?>"></label></div>
            </section>
            <section class="card">
                <h2>Düzenleme</h2>
                <label>Ana kategori<select name="category_id"><option value="0">— Seçilmedi —</option>
                    <?php foreach ($categories as $id => $name): ?><option value="<?= (int) $id ?>" <?= (int) $v('category_id') === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
                <label>Ek kategoriler<select name="category_ids[]" multiple size="6">
                    <?php foreach ($categories as $id => $name): ?><option value="<?= (int) $id ?>" <?= in_array((int) $id, $p['category_ids'] ?? [], true) ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
                <label>Marka<select name="brand_id"><option value="0">— Seçilmedi —</option>
                    <?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (int) $v('brand_id') === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
                <label>veya yeni marka<input name="new_brand" placeholder="Marka adı"></label>
                <label>Kondisyon<select name="item_condition"><?php foreach ($conditions as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('item_condition', 'new') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                <label>Garanti (ay)<input name="warranty_months" value="<?= e($v('warranty_months', '24')) ?>"></label>
            </section>
            <?php foreach ((array) app()->events()->filter('catalog.product_form.panels', [], ['product' => $p]) as $panel): ?><?= $panel /* modül panelleri kendi içeriğini kaçışlar */ ?><?php endforeach; ?>
        </aside>
    </div>
</form>
<?php if (!empty($p['images'])): ?>
    <form id="sort-images" method="post" action="<?= e(url($action . '/gorsel/sirala')) ?>"><?= csrf_field() ?></form>
    <?php foreach ($p['images'] as $img): ?><form id="rm-<?= (int) $img['id'] ?>" method="post" action="<?= e(url($action . '/gorsel/' . $img['id'] . '/sil')) ?>"><?= csrf_field() ?></form><?php endforeach; ?>
<?php endif; ?>
