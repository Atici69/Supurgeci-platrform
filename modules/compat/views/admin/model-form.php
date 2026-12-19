<?php /** @var array $m @var array $products @var string $q @var array $results @var array $allBrands */ ?>
<div class="toolbar">
    <a class="btn" href="<?= e(url('/yonetim/parca-bulucu')) ?>">← Parça bulucu</a>
    <a class="btn btn-ghost" href="<?= e(url('/yedek-parca/' . $m['brand_slug'] . '/' . $m['slug'])) ?>" target="_blank" rel="noopener">Vitrinde gör ↗</a>
    <form method="post" action="<?= e(url('/yonetim/parca-bulucu/' . $m['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="Model ve bütün ürün bağlantıları silinsin mi?">Modeli sil</button></form>
</div>
<div class="layout-2">
    <div>
        <section class="card">
            <h2>Bu modele uyan ürünler (<?= count($products) ?>)</h2>
            <table class="table"><thead><tr><th>Ürün</th><th>Stok kodu</th><th>Kaynak</th><th></th></tr></thead><tbody>
            <?php foreach ($products as $p): ?>
                <tr><td><a href="<?= e(url('/yonetim/urunler/' . $p['id'])) ?>"><?= e($p['name']) ?></a><?= $p['active'] ? '' : ' <span class="badge">Pasif</span>' ?></td><td><code><?= e($p['sku']) ?></code></td>
                    <td><?= ['auto' => 'Otomatik', 'import' => 'Aktarım', 'manual' => 'Elle'][$p['source']] ?? e($p['source']) ?></td>
                    <td class="right"><form method="post" action="<?= e(url('/yonetim/parca-bulucu/' . $m['id'] . '/urun/' . $p['id'] . '/cikar')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost">Çıkar</button></form></td></tr>
            <?php endforeach; ?>
            <?php if (!$products): ?><tr><td colspan="4" class="muted">Henüz bağlı ürün yok. Aşağıdan arayıp ekleyebilirsiniz.</td></tr><?php endif; ?>
            </tbody></table>
        </section>
        <section class="card">
            <h2>Ürün ekle</h2>
            <form class="filters" method="get"><input name="q" value="<?= e($q) ?>" placeholder="Ürün adı, stok kodu veya model ile ara"><button class="btn">Ara</button></form>
            <?php if ($q !== ''): ?>
                <form method="post" action="<?= e(url('/yonetim/parca-bulucu/' . $m['id'] . '/urun-ekle')) ?>">
                    <?= csrf_field() ?>
                    <table class="table"><thead><tr><th><input type="checkbox" data-check-all="ids[]" aria-label="Tümünü seç"></th><th>Ürün</th><th>Stok kodu</th></tr></thead><tbody>
                    <?php foreach ($results as $p): ?><tr><td><input type="checkbox" name="ids[]" value="<?= (int) $p['id'] ?>"></td><td><?= e($p['name']) ?></td><td><code><?= e($p['sku']) ?></code></td></tr><?php endforeach; ?>
                    <?php if (!$results): ?><tr><td colspan="3" class="muted">Eklenecek ürün bulunamadı.</td></tr><?php endif; ?>
                    </tbody></table>
                    <?php if ($results): ?><div class="form-actions"><button class="btn btn-primary">Seçilenleri bu modele bağla</button></div><?php endif; ?>
                </form>
            <?php endif; ?>
        </section>
    </div>
    <aside>
        <section class="card">
            <h2>Model bilgileri</h2>
            <form class="form" method="post" action="<?= e(url('/yonetim/parca-bulucu/kaydet')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                <label>Marka<select name="brand_id"><?php foreach ($allBrands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (int) $b['id'] === (int) $m['brand_id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
                <label>Model adı<input name="name" value="<?= e($m['name']) ?>" required maxlength="120"></label>
                <label>Adres (slug)<input name="slug" value="<?= e($m['slug']) ?>"></label>
                <label>Diğer adlar (virgülle)<input name="aliases" value="<?= e($m['aliases']) ?>"></label>
                <label>Sıra<input name="sort" value="<?= (int) $m['sort'] ?>"></label>
                <label class="check"><input type="checkbox" name="active" value="1" <?= $m['active'] ? 'checked' : '' ?>> Seçicide göster</label>
                <label class="check"><input type="checkbox" name="match" value="1"> Kaydettikten sonra ürün adlarından eşleştir</label>
                <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
            </form>
        </section>
    </aside>
</div>
