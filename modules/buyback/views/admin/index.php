<?php /** @var array $rows @var string $status @var string $q @var array $counts @var int $models @var int $priced */
use Sp\Modules\Buyback\Buyback;
$badge = ['new' => 'badge-warn', 'offered' => 'badge-info', 'accepted' => 'badge-info', 'received' => 'badge-info', 'inspected' => 'badge-info', 'paid' => 'badge-ok', 'rejected' => 'badge-muted', 'cancelled' => 'badge-muted'];
echo $this->render('buyback::admin/_tabs', ['active' => 'talepler']); ?>
<?php if ($priced < $models): ?>
    <div class="alert alert-info"><?= $models - $priced ?> modelin sıfır fiyatı girilmemiş. Bu modellerde müşteriye otomatik aralık gösterilmez, teklifi siz verirsiniz.
        <a href="<?= e(url('/yonetim/robotunu-sat/modeller?fiyat=yok')) ?>">Fiyatları gir</a></div>
<?php endif; ?>
<div class="toolbar">
    <div class="tabs" style="display:flex;gap:6px;flex-wrap:wrap">
        <a href="<?= e(url('/yonetim/robotunu-sat')) ?>" class="<?= $status === '' ? 'is-active' : '' ?>">Tümü (<?= array_sum($counts) ?>)</a>
        <?php foreach (Buyback::STATUSES as $k => $l): ?><a href="<?= e(url('/yonetim/robotunu-sat?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-active' : '' ?>"><?= e($l) ?> (<?= (int) ($counts[$k] ?? 0) ?>)</a><?php endforeach; ?>
    </div>
    <form method="get" action="<?= e(url('/yonetim/robotunu-sat')) ?>" class="inline-form"><?php if ($status): ?><input type="hidden" name="durum" value="<?= e($status) ?>"><?php endif; ?>
        <input name="q" value="<?= e($q) ?>" placeholder="Ad, telefon, model ara"><button class="btn">Ara</button></form>
</div>
<section class="card">
    <table class="table">
        <thead><tr><th>No</th><th>Tarih</th><th>Robot</th><th>Müşteri</th><th>Tahmini aralık</th><th>Net</th><th>Dosya</th><th>Durum</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><a href="<?= e(url('/yonetim/robotunu-sat/talep/' . $r['id'])) ?>">#<?= (int) $r['id'] ?></a></td>
                <td><?= e(date('d.m.Y H:i', strtotime((string) $r['created_at']))) ?></td>
                <td><a href="<?= e(url('/yonetim/robotunu-sat/talep/' . $r['id'])) ?>"><?= e($r['brand_text'] . ' ' . $r['model_text']) ?></a></td>
                <td><?= e($r['name']) ?><br><span class="muted small"><?= e($r['phone']) ?><?= $r['city'] !== '' ? ' · ' . e($r['city']) : '' ?></span></td>
                <td><?= (float) $r['offer_max'] > 0 ? e(money((float) $r['offer_min'])) . ' - ' . e(money((float) $r['offer_max'])) : '<span class="muted">Teklif bekliyor</span>' ?></td>
                <td><?= (float) $r['final_price'] > 0 ? e(money((float) $r['final_price'])) : '-' ?></td>
                <td><?= (int) $r['file_count'] ?: '-' ?></td>
                <td><span class="badge <?= $badge[$r['status']] ?? '' ?>"><?= e(Buyback::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8" class="muted">Bu listede talep yok.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
