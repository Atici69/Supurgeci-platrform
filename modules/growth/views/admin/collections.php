<?php /** @var array $rows @var array|null $edit */
$c = $edit ?? ['id' => 0, 'name' => '', 'slug' => '', 'description' => '', 'active' => 1, 'codes' => '']; ?>
<div class="layout-2">
<section class="card">
    <h2>Koleksiyonlar</h2>
    <p class="muted small">Elle seçilmiş ürün listeleri, ör. "Evcil hayvan sahipleri için". Her koleksiyonun kendi sayfası olur; ana sayfaya da "Koleksiyon vitrini" bölümüyle eklenebilir.</p>
    <table class="table"><thead><tr><th>Koleksiyon</th><th>Adres</th><th class="right">Ürün</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $x): ?>
        <tr><td><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['name']) ?></strong></a><?= !$x['active'] ? ' <span class="badge">Kapalı</span>' : '' ?></td>
            <td class="small"><a href="<?= e(url('/koleksiyon/' . $x['slug'])) ?>" target="_blank" rel="noopener">/koleksiyon/<?= e($x['slug']) ?></a></td>
            <td class="right"><?= (int) $x['n'] ?></td>
            <td class="right"><form method="post" action="<?= e(url('/yonetim/koleksiyonlar/' . $x['id'] . '/sil')) ?>" onsubmit="return confirm('Koleksiyon silinsin mi? Ürünler silinmez.')"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Sil</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Henüz koleksiyon yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2><?= $c['id'] ? 'Koleksiyonu düzenle' : 'Koleksiyon oluştur' ?></h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/koleksiyonlar')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <label>Ad<input name="name" value="<?= e($c['name']) ?>" required></label>
        <label>Adres (boş: addan)<input name="slug" value="<?= e($c['slug']) ?>"></label>
        <label>Açıklama<textarea name="description" rows="3"><?= e(strip_tags((string) $c['description'])) ?></textarea></label>
        <label>Ürünler (stok kodu veya barkod; satır, boşluk ya da virgülle)<textarea name="codes" rows="6"><?= e($c['codes']) ?></textarea></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $c['active'] ? 'checked' : '' ?>> Açık</label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($c['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
    </form>
</section>
</aside>
</div>
