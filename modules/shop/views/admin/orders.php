<?php /** @var array $rows @var int $total @var int $page @var int $pages @var array $counts @var array $filters */
use Sp\Modules\Shop\Orders;
$f = fn(string $k) => is_scalar($filters[$k] ?? null) ? (string) $filters[$k] : '';
?>
<div class="tabs">
    <a href="<?= e(url('/yonetim/siparisler')) ?>" class="<?= $f('durum') === '' ? 'is-on' : '' ?>">Tümü (<?= array_sum($counts) ?>)</a>
    <?php foreach (Orders::STATUSES as $k => $l): ?><a href="<?= e(url('/yonetim/siparisler?durum=' . $k)) ?>" class="<?= $f('durum') === $k ? 'is-on' : '' ?>"><?= e($l) ?> (<?= (int) ($counts[$k] ?? 0) ?>)</a><?php endforeach; ?>
</div>
<form class="filters" method="get">
    <?php if ($f('durum') !== ''): ?><input type="hidden" name="durum" value="<?= e($f('durum')) ?>"><?php endif; ?>
    <input name="q" value="<?= e($f('q')) ?>" placeholder="Sipariş no, müşteri, e-posta veya telefon">
    <select name="odeme"><option value="">Ödeme durumu</option><?php foreach (Orders::PAYMENT_STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $f('odeme') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <button class="btn">Filtrele</button>
    <a class="btn btn-ghost" href="<?= e(url('/yonetim/siparisler/disa-aktar')) ?>">Excel'e aktar (CSV)</a>
</form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Sipariş</th><th>Tarih</th><th>Müşteri</th><th>Durum</th><th>Ödeme</th><th class="right">Toplam</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o): ?>
        <tr><td><a href="<?= e(url('/yonetim/siparisler/' . $o['id'])) ?>"><strong><?= e($o['number']) ?></strong></a></td>
            <td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $o['created_at']))) ?></td>
            <td><?= e($o['customer_name']) ?><br><span class="muted small"><?= e($o['email']) ?><?= $o['customer_id'] ? '' : ' · misafir' ?></span></td>
            <td><span class="badge <?= in_array($o['status'], ['delivered', 'completed'], true) ? 'badge-ok' : '' ?>"><?= e(Orders::STATUSES[$o['status']] ?? $o['status']) ?></span></td>
            <td class="small"><?= e(Orders::PAYMENT_STATUSES[$o['payment_status']] ?? $o['payment_status']) ?><br><span class="muted"><?= e($o['payment_method']) ?></span></td>
            <td class="right"><strong><?= e(money((float) $o['grand_total'])) ?></strong></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Sipariş yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
