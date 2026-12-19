<?php /** @var array $rows @var int $total */ ?>
<div class="alert alert-info">Görseli olmayan ürünlerde vitrinde sahte fotoğraf gösterilmez; yerine sade bir "görsel hazırlanıyor" alanı görünür. Aşağıdaki <?= (int) $total ?> ürüne gerçek ürün fotoğrafı ekleyin.</div>
<section class="card"><table class="table">
    <thead><tr><th>Ürün</th><th>Stok kodu</th><th>Tedarikçi kodu</th><th>Durum</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
        <tr><td><?= e($p['name']) ?></td><td><code><?= e($p['sku']) ?></code></td><td><?= e($p['supplier_code'] ?: '—') ?></td>
            <td><span class="badge badge-<?= $p['active'] ? 'ok' : 'muted' ?>"><?= $p['active'] ? 'Yayında' : 'Kapalı' ?></span></td>
            <td class="right"><a class="btn btn-small" href="<?= e(url('/yonetim/urunler/' . $p['id'] . '#gorseller')) ?>">Görsel ekle</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="ok">Tüm ürünlerin görseli var. 👍</td></tr><?php endif; ?>
    </tbody>
</table></section>
<?= $this->insert('system::pagination', get_defined_vars()) ?>
