<?php
/** @var array $rows @var int $total @var array $filters @var array $categories @var array $brands @var \Sp\Modules\Media\MediaService $media */
$f = fn(string $k) => (string) ($filters[$k] ?? '');
?>
<div class="toolbar">
    <a class="btn btn-primary" href="<?= e(url('/yonetim/urunler/yeni')) ?>">Yeni ürün</a>
    <a class="btn" href="<?= e(url('/yonetim/urunler/eksik-gorsel')) ?>">Görseli eksik ürünler</a>
    <span class="muted"><?= number_format($total, 0, ',', '.') ?> ürün</span>
</div>
<form class="card form filters" method="get">
    <div class="grid-4">
        <label>Ara<input name="q" value="<?= e($f('q')) ?>" placeholder="Ad, stok kodu, barkod, model"></label>
        <label>Kategori<select name="kategori"><option value="">Tümü</option>
            <?php foreach ($categories as $id => $name): ?><option value="<?= (int) $id ?>" <?= $f('kategori') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label>Marka<select name="marka"><option value="">Tümü</option>
            <?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $f('marka') === (string) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
        <label>Durum<select name="durum"><option value="">Tümü</option><option value="aktif" <?= $f('durum') === 'aktif' ? 'selected' : '' ?>>Yayında</option><option value="pasif" <?= $f('durum') === 'pasif' ? 'selected' : '' ?>>Yayında değil</option></select></label>
        <label>Kondisyon<select name="kondisyon"><option value="">Tümü</option>
            <?php foreach (\Sp\Modules\Catalog\Catalog::CONDITIONS as $k => $l): ?><option value="<?= e($k) ?>" <?= $f('kondisyon') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Stok<select name="stok"><option value="">Tümü</option><option value="yok" <?= $f('stok') === 'yok' ? 'selected' : '' ?>>Stokta olmayan</option></select></label>
        <label>Görsel<select name="gorsel"><option value="">Tümü</option><option value="yok" <?= $f('gorsel') === 'yok' ? 'selected' : '' ?>>Görseli olmayan</option></select></label>
        <div class="form-actions"><button class="btn">Filtrele</button><a class="btn btn-ghost" href="<?= e(url('/yonetim/urunler')) ?>">Temizle</a></div>
    </div>
</form>

<form method="post" action="<?= e(url('/yonetim/urunler/toplu')) ?>">
    <?= csrf_field() ?>
    <section class="card">
        <div class="bulk-bar">
            <select name="action" aria-label="Toplu işlem">
                <option value="">Seçilenlere uygula…</option>
                <option value="activate">Yayına al</option><option value="deactivate">Yayından kaldır</option>
                <option value="feature">Öne çıkar</option><option value="unfeature">Öne çıkarmayı kaldır</option>
                <option value="price">Fiyatı % değiştir</option><option value="lock">Fiyatı kilitle</option><option value="unlock">Fiyat kilidini aç</option>
                <option value="category">Kategoriye taşı</option><option value="delete">Sil</option>
            </select>
            <input name="percent" placeholder="% (ör. 10 veya -5)" size="12">
            <select name="category_id"><option value="">Kategori…</option><?php foreach ($categories as $id => $name): ?><option value="<?= (int) $id ?>"><?= e($name) ?></option><?php endforeach; ?></select>
            <button class="btn" data-confirm="Seçili ürünlere uygulansın mı?">Uygula</button>
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th><input type="checkbox" data-check-all=".row-check" aria-label="Tümünü seç"></th><th></th><th>Ürün</th><th>Stok kodu</th><th class="right">Fiyat</th><th class="right">Stok</th><th>Durum</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $p): $disc = \Sp\Modules\Catalog\Catalog::discountPercent($p); ?>
                <tr>
                    <td><input class="row-check" type="checkbox" name="ids[]" value="<?= (int) $p['id'] ?>"></td>
                    <td><?php if ($p['image']): ?><img class="thumb" src="<?= e($media->url($p['image'], 'thumb')) ?>" alt="" loading="lazy"><?php else: ?><span class="thumb thumb-missing" title="Görsel yok">!</span><?php endif; ?></td>
                    <td><a href="<?= e(url('/yonetim/urunler/' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a>
                        <div class="small muted"><?= e($p['brand_name'] ?? '') ?><?= $p['item_condition'] !== 'new' ? ' · ' . e(\Sp\Modules\Catalog\Catalog::CONDITIONS[$p['item_condition']] ?? '') : '' ?><?= $p['price_locked'] ? ' · 🔒 fiyat kilitli' : '' ?></div></td>
                    <td><code><?= e($p['sku']) ?></code></td>
                    <td class="right nowrap"><?= e(money($p['price'])) ?><?php if ($disc): ?><div class="small muted"><s><?= e(money($p['compare_price'])) ?></s> −%<?= $disc ?></div><?php endif; ?><?php if (app()->container->has('deals')): ?><div class="small"><a href="<?= e(url('/yonetim/firsatlar?urun=' . $p['id'])) ?>">Fırsat yap</a></div><?php endif; ?></td>
                    <td class="right <?= $p['track_stock'] && $p['stock'] <= 0 ? 'err' : '' ?>"><?= $p['track_stock'] ? (int) $p['stock'] : '∞' ?></td>
                    <td><span class="badge badge-<?= $p['active'] ? 'ok' : 'muted' ?>"><?= $p['active'] ? 'Yayında' : 'Kapalı' ?></span><?= $p['featured'] ? ' <span class="badge badge-info">Öne çıkan</span>' : '' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="7" class="muted">Ürün bulunamadı.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
</form>
<?= $this->insert('system::pagination', get_defined_vars()) ?>
