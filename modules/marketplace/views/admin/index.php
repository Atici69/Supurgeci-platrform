<?php /** @var array $rows */
$badge = fn(string $s) => ['ready' => '<span class="badge badge-ok">Hazır</span>', 'untested' => '<span class="badge badge-info" title="Belgeye göre yazıldı, ilk canlı denemede kontrol edilecek">Canlı hesapla denenecek</span>',
    'pending' => '<span class="badge badge-warn">Teknik belge bekleniyor</span>'][$s] ?? ''; ?>
<p class="help">Pazaryerinin API bilgilerini girip açın, ürünleri barkodla bağlayın. Fiyat ve stok değiştikçe 10 dakikada bir gönderilir, pazaryeri siparişleri siteye
    düşer ve stoktan düşülür; bir yerde satılan ürün her yerde azalır. Fiyat her pazaryeri için ayrı kâr marjıyla hesaplanır.</p>
<section class="card">
    <table class="table"><thead><tr><th>Pazaryeri</th><th>Bağlantı</th><th>Durum</th><th class="right">Bağlı ürün</th><th class="right">Hatalı</th><th class="right">Son 30 gün sipariş</th></tr></thead><tbody>
    <?php foreach ($rows as $row): ?>
        <tr><td><a href="<?= e(url('/yonetim/pazaryeri/' . $row['code'])) ?>"><strong><?= e($row['c']->label()) ?></strong></a></td>
            <td><?= $badge($row['c']->status()) ?></td>
            <td><?= $row['active'] ? '<span class="badge badge-ok">Açık</span>' : '<span class="badge">Kapalı</span>' ?></td>
            <td class="right"><?= (int) $row['listings'] ?></td><td class="right"><?= $row['errors'] ? '<span class="text-danger">' . (int) $row['errors'] . '</span>' : 0 ?></td>
            <td class="right"><?= (int) $row['orders'] ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
</section>
