<?php /** @var array $rows @var array|null $edit */
$b = $edit ?? ['id' => 0, 'name' => '', 'discount_percent' => 10, 'active' => 1, 'items' => []];
$lines = implode("\n", array_map(fn($i) => ($i['sku'] ?? '') . ' x' . $i['qty'], $b['items'])); ?>
<div class="layout-2">
<section class="card">
    <h2>Takım ürünler</h2>
    <p class="muted small">Takımdaki bütün ürünler sepette olunca indirim kendiliğinden uygulanır. Ürün sayfalarında "Takımı sepete ekle" kutusu çıkar. Stok her ürünün kendi stoğundan düşer.</p>
    <table class="table"><thead><tr><th>Takım</th><th>Ürünler</th><th class="right">Fiyat</th></tr></thead><tbody>
    <?php foreach ($rows as $x): ?>
        <tr><td><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['name']) ?></strong></a> <?= !$x['active'] ? '<span class="badge">Kapalı</span>' : (!$x['available'] ? '<span class="badge">Stok yok</span>' : '') ?><div class="muted small">%<?= e((string) (float) $x['discount_percent']) ?> indirim</div></td>
            <td class="small"><?= e(implode(', ', array_map(fn($i) => ($i['qty'] > 1 ? $i['qty'] . '× ' : '') . $i['name'], $x['items']))) ?></td>
            <td class="right"><s class="muted small"><?= e(money($x['total'])) ?></s><br><b><?= e(money($x['bundle_price'])) ?></b></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="3" class="muted">Henüz takım yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2><?= $b['id'] ? 'Takımı düzenle' : 'Takım oluştur' ?></h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/takimlar')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
        <label>Takım adı<input name="name" value="<?= e($b['name']) ?>" required placeholder="ör. Roborock S7 bakım seti"></label>
        <label>Takım indirimi (%)<input name="discount_percent" value="<?= e((string) (float) $b['discount_percent']) ?>" inputmode="decimal"></label>
        <label>Ürünler (her satıra stok kodu veya barkod, adet için x2)<textarea name="items" rows="5" required placeholder="SPG-1042&#10;SPG-1050 x2&#10;SPG-1077"><?= e($lines) ?></textarea></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $b['active'] ? 'checked' : '' ?>> Açık</label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($b['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
    </form>
</section>
</aside>
</div>
