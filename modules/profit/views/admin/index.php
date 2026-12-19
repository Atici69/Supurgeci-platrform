<?php /** @var array $r @var string $from @var string $to @var string $group @var string $tab @var string $preset @var array $query */
$t = $r['totals'];
$q = fn(array $over) => '?' . http_build_query(array_merge($query, $over));
$m = fn(float $v) => money($v);
$tone = fn(float $v) => $v < 0 ? ' class="text-danger"' : ''; ?>
<form class="toolbar" method="get">
    <select name="donem" onchange="this.form.querySelector('[data-custom]').hidden = this.value !== 'ozel'">
        <?php foreach (['bugun' => 'Bugün', 'son-7' => 'Son 7 gün', 'bu-ay' => 'Bu ay', 'gecen-ay' => 'Geçen ay', 'son-30' => 'Son 30 gün', 'bu-yil' => 'Bu yıl', 'ozel' => 'Tarih seç'] as $k => $v): ?>
            <option value="<?= $k ?>" <?= $preset === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
    </select>
    <span data-custom <?= $preset === 'ozel' ? '' : 'hidden' ?>><input type="date" name="bas" value="<?= e($from) ?>"> – <input type="date" name="bit" value="<?= e($to) ?>"></span>
    <input type="hidden" name="gore" value="<?= e($tab) ?>">
    <button class="btn">Göster</button>
    <a class="btn btn-ghost" href="<?= e(url('/yonetim/kar-zarar/disari-aktar') . $q([])) ?>">Excel/CSV indir</a>
    <span class="muted small"><?= e(date('d.m.Y', strtotime($from))) ?> – <?= e(date('d.m.Y', strtotime($to))) ?></span>
</form>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Tahsilat (KDV dahil)</span><strong><?= $m($t['gross']) ?></strong><span class="muted small"><?= (int) $t['orders'] ?> sipariş</span></div>
    <div class="stat"><span class="stat-label">Net satış (KDV hariç)</span><strong><?= $m($t['net']) ?></strong><span class="muted small">KDV <?= $m($t['vat']) ?></span></div>
    <div class="stat"><span class="stat-label">Maliyet ve giderler</span><strong><?= $m($t['cost'] + $t['commission'] + $t['shipping_cost'] + $t['other']) ?></strong>
        <span class="muted small">ürün <?= $m($t['cost']) ?> · komisyon <?= $m($t['commission']) ?> · kargo <?= $m($t['shipping_cost']) ?></span></div>
    <div class="stat"><span class="stat-label">Net kâr</span><strong<?= $tone($t['profit']) ?>><?= $m($t['profit']) ?></strong><span class="muted small">%<?= e(number_format($t['margin'], 1, ',', '')) ?> marj</span></div>
</div>
<?php if ($t['missing_cost'] > 0): ?>
    <p class="text-danger small"><?= (int) $t['missing_cost'] ?> satılan üründe alış maliyeti girilmemiş; bu ürünlerin maliyeti 0 sayıldığı için kâr olduğundan yüksek görünür.
        Ürün sayfasında "Alış fiyatı (KDV hariç)" alanını doldurun ya da ürün aktarımında alış fiyatı alanını eşleştirin.</p>
<?php endif; ?>
<?php if ($r['periods']): $max = max(1, max(array_map(fn($p) => max(abs($p['profit']), $p['net']), $r['periods']))); ?>
<section class="card">
    <div class="card-head"><h2><?= $group === 'month' ? 'Aylara' : 'Günlere' ?> göre</h2><span class="muted small">mavi: net satış · yeşil: net kâr</span></div>
    <div class="table-wrap"><table class="table"><thead><tr><th><?= $group === 'month' ? 'Ay' : 'Gün' ?></th><th class="right">Sipariş</th><th class="right">Net satış</th><th class="right">Net kâr</th><th style="width:40%"></th></tr></thead><tbody>
    <?php foreach ($r['periods'] as $p): ?>
        <tr><td><?= e($group === 'month' ? $p['period'] : date('d.m', strtotime($p['period']))) ?></td><td class="right"><?= (int) $p['orders'] ?></td>
            <td class="right"><?= $m($p['net']) ?></td><td class="right"<?= $tone($p['profit']) ?>><?= $m($p['profit']) ?></td>
            <td><div class="progress" style="margin-bottom:3px"><span style="width:<?= round($p['net'] / $max * 100) ?>%"></span></div>
                <div class="progress"><span style="width:<?= round(max(0, $p['profit']) / $max * 100) ?>%;background:var(--ok)"></span></div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<section class="card">
    <div class="card-head"><h2>Ayrıntı</h2>
        <span class="small"><?php foreach (['product' => 'Ürün', 'brand' => 'Marka', 'category' => 'Kategori', 'order' => 'Sipariş'] as $k => $v): ?>
            <?= $tab === $k ? '<strong>' . $v . '</strong>' : '<a href="' . e($q(['gore' => $k])) . '">' . $v . '</a>' ?> &nbsp;<?php endforeach; ?></span></div>
    <?php if ($tab === 'order'): ?>
        <div class="table-wrap"><table class="table"><thead><tr><th>Sipariş</th><th>Tarih</th><th class="right">Net satış</th><th class="right">Maliyet</th><th class="right">Komisyon</th><th class="right">Kargo</th><th class="right">Net kâr</th><th class="right">Marj</th></tr></thead><tbody>
        <?php foreach (array_reverse($r['orders']) as $o): ?>
            <tr><td><a href="<?= e(url('/yonetim/siparisler/' . $o['id'])) ?>"><?= e($o['number']) ?></a><?= $o['missing_cost'] ? ' <span class="badge badge-warn" title="Maliyeti girilmemiş ürün var">!</span>' : '' ?></td>
                <td><?= e(date('d.m.Y', strtotime($o['date']))) ?></td><td class="right"><?= $m($o['net']) ?></td><td class="right"><?= $m($o['cost']) ?></td>
                <td class="right"><?= $m($o['commission']) ?></td><td class="right"><?= $m($o['shipping_cost']) ?></td><td class="right"<?= $tone($o['profit']) ?>><?= $m($o['profit']) ?></td>
                <td class="right">%<?= e(number_format($o['margin'], 1, ',', '')) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php else: $list = array_slice($r['by'][$tab], 0, 100, true); ?>
        <div class="table-wrap"><table class="table"><thead><tr><th><?= ['product' => 'Ürün', 'brand' => 'Marka', 'category' => 'Kategori'][$tab] ?></th><th class="right">Adet</th><th class="right">Net satış</th><th class="right">Maliyet</th><th class="right">Net kâr</th><th class="right">Marj</th></tr></thead><tbody>
        <?php foreach ($list as $id => $x): ?>
            <tr><td><?= $tab === 'product' && $id ? '<a href="' . e(url('/yonetim/urunler/' . $id)) . '">' . e($x['label']) . '</a>' : e($x['label']) ?><?= $x['no_cost'] ? ' <span class="badge badge-warn" title="Maliyeti girilmemiş">maliyet yok</span>' : '' ?></td>
                <td class="right"><?= (int) $x['qty'] ?></td><td class="right"><?= $m($x['net']) ?></td><td class="right"><?= $m($x['cost']) ?></td>
                <td class="right"<?= $tone($x['profit']) ?>><?= $m($x['profit']) ?></td><td class="right">%<?= e(number_format($x['margin'], 1, ',', '')) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$list): ?><tr><td colspan="6" class="muted">Bu dönemde ödenmiş sipariş yok.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?php endif; ?>
    <p class="help">Komisyon ve kargo gideri oranları Ayarlar › Kâr-zarar giderleri bölümünden girilir. Ürün maliyetleri KDV hariç alış fiyatıdır; sipariş anındaki maliyet saklanır.</p>
</section>
