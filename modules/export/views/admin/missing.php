<?php /** @var array $rows */ ?>
<p class="help">En çok satanlardan başlayarak, ihracat bilgisi (GTİP, ağırlık ya da İngilizce ad) eksik aktif ürünler.</p>
<section class="card"><table class="table"><thead><tr><th>Ürün</th><th>GTİP</th><th>Ağırlık</th><th>İngilizce ad</th></tr></thead><tbody>
<?php foreach ($rows as $p): ?>
    <tr><td><a href="<?= e(url('/yonetim/urunler/' . $p['id'])) ?>"><?= e($p['name']) ?></a><div class="muted small"><?= e($p['sku']) ?></div></td>
        <td><?= ($p['hs_code'] ?? '') !== '' ? e($p['hs_code']) : '<span class="text-danger">eksik</span>' ?></td>
        <td><?= (float) ($p['net_weight'] ?? 0) > 0 || (float) $p['weight'] > 0 ? e(number_format((float) (($p['net_weight'] ?? 0) ?: $p['weight']), 2, ',', '')) . ' kg' : '<span class="text-danger">eksik</span>' ?></td>
        <td><?= ($p['name_en'] ?? '') !== '' ? e($p['name_en']) : '<span class="text-danger">eksik</span>' ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4" class="muted">Eksik bilgisi olan ürün yok.</td></tr><?php endif; ?>
</tbody></table></section>
