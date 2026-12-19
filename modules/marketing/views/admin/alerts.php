<?php /** @var array $rows */ ?>
<p class="help">Müşterilerin "Gelince haber ver" ve "Fiyatı düşünce haber ver" ile bıraktığı bekleyen alarmlar. Talebi çok olan ürünleri öne almak için kullanabilirsiniz.</p>
<section class="card"><table class="table"><thead><tr><th>Ürün</th><th>Alarm</th><th class="right">Bekleyen</th><th class="right">Stok</th><th class="right">Fiyat</th></tr></thead><tbody>
<?php foreach ($rows as $x): ?>
    <tr><td><a href="<?= e(url('/yonetim/urunler/' . $x['product_id'])) ?>"><?= e($x['name']) ?></a></td><td><?= $x['type'] === 'stock' ? 'Gelince haber ver' : 'Fiyat düşünce' ?></td>
        <td class="right"><strong><?= (int) $x['n'] ?></strong></td><td class="right"><?= (int) $x['stock'] ?></td><td class="right"><?= e(money((float) $x['price'])) ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="muted">Bekleyen alarm yok.</td></tr><?php endif; ?>
</tbody></table></section>
