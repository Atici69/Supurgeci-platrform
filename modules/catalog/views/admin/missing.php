<?php /** @var array $rows @var int $total */ ?>
<div class="alert alert-info">Görseli olmayan ürünlerde vitrinde sahte fotoğraf gösterilmez; yerine sade bir "görsel hazırlanıyor" alanı görünür. Aşağıdaki <?= (int) $total ?> ürüne gerçek ürün fotoğrafı ekleyin.</div>
<?php if ($rows): ?>
<section class="card">
    <h2>Adresten fotoğraf ekle</h2>
    <p class="muted">Her satıra <code>ürün no;adres</code> yazın. Adres bir fotoğraf dosyasıysa doğrudan indirilir; tedarikçinin ürün sayfasıysa
        sayfadaki ürün fotoğrafları (en fazla <?= \Sp\Modules\Catalog\ImageFetcher::MAX_PER_PRODUCT ?>) bulunup eklenir. Ürün no, listedeki "Görsel ekle" bağlantısındaki sayıdır.</p>
    <form method="post" action="<?= e(url('/yonetim/urunler/eksik-gorsel')) ?>">
        <?= csrf_field() ?>
        <label>Satırlar<textarea name="lines" rows="6" placeholder="9762;https://tedarikci.com/urun-sayfasi"></textarea></label>
        <button class="btn btn-primary">Fotoğrafları ekle</button>
    </form>
</section>
<?php endif; ?>
<section class="card"><table class="table">
    <thead><tr><th>No</th><th>Ürün</th><th>Stok kodu</th><th>Tedarikçi kodu</th><th>Durum</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
        <tr><td class="muted"><?= (int) $p['id'] ?></td><td><?= e($p['name']) ?></td><td><code><?= e($p['sku']) ?></code></td><td><?= e($p['supplier_code'] ?: '—') ?></td>
            <td><span class="badge badge-<?= $p['active'] ? 'ok' : 'muted' ?>"><?= $p['active'] ? 'Yayında' : 'Kapalı' ?></span></td>
            <td class="right"><a class="btn btn-small" href="<?= e(url('/yonetim/urunler/' . $p['id'] . '#gorseller')) ?>">Görsel ekle</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="ok">Tüm ürünlerin görseli var. 👍</td></tr><?php endif; ?>
    </tbody>
</table></section>
<?= $this->insert('system::pagination', get_defined_vars()) ?>
