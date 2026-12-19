<?php /** @var array $rows @var array|null $edit @var array $categoryOptions @var array $brands */
$c = $edit ?? ['id' => 0, 'code' => '', 'type' => 'percent', 'value' => 10, 'min_total' => 0, 'max_discount' => 0, 'starts_at' => null, 'ends_at' => null, 'usage_limit' => 0,
    'per_customer' => 1, 'first_order_only' => 0, 'category_ids' => '', 'brand_ids' => '', 'note' => '', 'active' => 1];
$cats = array_map('intval', array_filter(explode(',', (string) $c['category_ids'])));
$brs = array_map('intval', array_filter(explode(',', (string) $c['brand_ids'])));
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : ''; ?>
<div class="layout-2">
<section class="card">
    <h2>Kuponlar</h2>
    <table class="table"><thead><tr><th>Kod</th><th>İndirim</th><th>Koşul</th><th>Geçerlilik</th><th class="right">Kullanım</th></tr></thead><tbody>
    <?php foreach ($rows as $x): $expired = $x['ends_at'] && $x['ends_at'] < date('Y-m-d H:i:s'); ?>
        <tr><td><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['code']) ?></strong></a><?= !$x['active'] ? ' <span class="badge">Kapalı</span>' : ($expired ? ' <span class="badge">Süresi doldu</span>' : '') ?><div class="muted small"><?= e($x['note']) ?></div></td>
            <td><?= $x['type'] === 'percent' ? '%' . e(rtrim(rtrim((string) $x['value'], '0'), '.')) : ($x['type'] === 'fixed' ? e(money((float) $x['value'])) : 'Ücretsiz kargo') ?></td>
            <td class="small"><?= (float) $x['min_total'] > 0 ? e(money((float) $x['min_total'])) . ' üzeri' : '' ?><?= $x['first_order_only'] ? ' · ilk sipariş' : '' ?><?= $x['category_ids'] !== '' || $x['brand_ids'] !== '' ? ' · seçili ürünler' : '' ?></td>
            <td class="small"><?= $x['ends_at'] ? 'son: ' . e(date('d.m.Y H:i', strtotime((string) $x['ends_at']))) : 'süresiz' ?></td>
            <td class="right"><?= (int) $x['used_count'] ?><?= (int) $x['usage_limit'] ? ' / ' . (int) $x['usage_limit'] : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Henüz kupon yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2><?= $c['id'] ? e($c['code']) . ' kuponunu düzenle' : 'Kupon oluştur' ?></h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/kuponlar')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <label>Kod<input name="code" value="<?= e($c['code']) ?>" maxlength="60" placeholder="ör. HOSGELDIN10 (boş: otomatik)"></label>
        <div class="grid-2">
            <label>Tür<select name="type"><?php foreach (\Sp\Modules\Marketing\Coupons::TYPES as $k => $v): ?><option value="<?= $k ?>" <?= $c['type'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
            <label>Değer (% ya da TL)<input name="value" value="<?= e((string) $c['value']) ?>" inputmode="decimal"></label>
            <label>En az sepet (TL)<input name="min_total" value="<?= (float) $c['min_total'] ?: '' ?>" inputmode="decimal"></label>
            <label>En fazla indirim (TL)<input name="max_discount" value="<?= (float) $c['max_discount'] ?: '' ?>" inputmode="decimal"></label>
            <label>Başlangıç<input type="datetime-local" name="starts_at" value="<?= e($dt($c['starts_at'])) ?>"></label>
            <label>Bitiş<input type="datetime-local" name="ends_at" value="<?= e($dt($c['ends_at'])) ?>"></label>
            <label>Toplam kullanım (0: sınırsız)<input name="usage_limit" value="<?= (int) $c['usage_limit'] ?>" inputmode="numeric"></label>
            <label>Kişi başı (0: sınırsız)<input name="per_customer" value="<?= (int) $c['per_customer'] ?>" inputmode="numeric"></label>
        </div>
        <label class="check"><input type="checkbox" name="first_order_only" value="1" <?= $c['first_order_only'] ? 'checked' : '' ?>> Yalnızca ilk siparişte</label>
        <label>Yalnızca bu kategorilerde (boş: tümü)<select name="category_ids[]" multiple size="4"><?php foreach ($categoryOptions as $id => $n): ?><option value="<?= (int) $id ?>" <?= in_array((int) $id, $cats, true) ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
        <label>Yalnızca bu markalarda (boş: tümü)<select name="brand_ids[]" multiple size="4"><?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= in_array((int) $b['id'], $brs, true) ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
        <label>Not<input name="note" value="<?= e($c['note']) ?>" maxlength="190" placeholder="ör. Instagram kampanyası"></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $c['active'] ? 'checked' : '' ?>> Açık</label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($c['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
    </form>
    <?php if ($c['id']): ?><form method="post" action="<?= e(url('/yonetim/kuponlar/' . $c['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-danger btn-sm">Kuponu kapat</button></form><?php endif; ?>
</section>
</aside>
</div>
