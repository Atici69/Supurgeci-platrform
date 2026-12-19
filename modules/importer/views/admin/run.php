<?php /** @var array $run @var array|null $s @var array $items @var string $filter */
use Sp\Modules\Importer\View;
$live = in_array($run['status'], ['queued', 'running'], true);
$pct = $run['total'] > 0 ? min(100, (int) floor($run['processed'] / $run['total'] * 100)) : ($live ? 0 : 100); ?>
<div class="toolbar">
    <?php if ($s): ?><a class="btn btn-ghost" href="<?= e(url('/yonetim/aktarim/' . $s['id'])) ?>">‹ <?= e($s['name']) ?></a><?php endif; ?>
    <?php if ($live): ?>
        <form method="post" action="<?= e(url('/yonetim/aktarim/calisma/' . $run['id'] . '/durdur')) ?>"><?= csrf_field() ?><button class="btn btn-danger">Durdur</button></form>
    <?php endif; ?>
</div>
<section class="card" <?= $live ? 'data-import-run="' . (int) $run['id'] . '"' : '' ?>>
    <div class="card-head"><h2><?= e(View::status($run['status'])) ?></h2><span class="muted small" data-run-count><?= (int) $run['processed'] ?> / <?= (int) $run['total'] ?></span></div>
    <div class="progress"><span style="width:<?= $pct ?>%" data-run-bar></span></div>
    <div class="stat-grid" style="margin-top:16px">
        <div class="stat"><span class="stat-label">Yeni</span><strong data-run="created"><?= (int) $run['created'] ?></strong></div>
        <div class="stat"><span class="stat-label">Güncellendi</span><strong data-run="updated"><?= (int) $run['updated'] ?></strong></div>
        <div class="stat"><span class="stat-label">Değişmedi</span><strong data-run="unchanged"><?= (int) $run['unchanged'] ?></strong></div>
        <div class="stat"><span class="stat-label">Atlandı / hatalı</span><strong><span data-run="skipped"><?= (int) $run['skipped'] ?></span> / <span data-run="errors"><?= (int) $run['errors'] ?></span></strong></div>
    </div>
    <p data-run-message><?= e($run['message']) ?></p>
    <?php if ($live): ?><p class="help">Aktarım arka planda devam eder, bu sayfayı kapatabilirsiniz. Sayfa açıkken ilerleme kendiliğinden güncellenir.</p><?php endif; ?>
</section>
<?php if ($items || $filter): ?>
<section class="card">
    <div class="card-head"><h2>Aktarılamayan ürünler</h2>
        <span class="small"><a href="?">Tümü</a> · <a href="?durum=error">Hatalı</a> · <a href="?durum=skipped">Atlanan</a></span></div>
    <table class="table"><thead><tr><th>Ürün no</th><th>Ürün</th><th>Durum</th><th>Neden</th></tr></thead><tbody>
    <?php foreach ($items as $it): ?>
        <tr><td class="small"><?= e($it['external_id']) ?></td><td><?= $it['product_id'] ? '<a href="' . e(url('/yonetim/urunler/' . $it['product_id'])) . '">' . e($it['name']) . '</a>' : e($it['name']) ?></td>
            <td><?= $it['status'] === 'error' ? '<span class="badge badge-err">Hata</span>' : '<span class="badge">Atlandı</span>' ?></td><td class="small"><?= e($it['message']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
</section>
<?php endif; ?>
<?php if ($live): ?>
<script>
(function () {
    var box = document.querySelector('[data-import-run]');
    if (!box) return;
    var url = <?= json_encode(url('/yonetim/aktarim/calisma/' . (int) $run['id'] . '/durum')) ?>, tries = 0;
    function tick() {
        fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (j) {
            var d = j.data || {};
            ['created', 'updated', 'unchanged', 'skipped', 'errors'].forEach(function (k) { var el = box.querySelector('[data-run="' + k + '"]'); if (el) el.textContent = d[k]; });
            box.querySelector('[data-run-count]').textContent = d.processed + ' / ' + d.total;
            box.querySelector('[data-run-bar]').style.width = (d.total > 0 ? Math.min(100, Math.floor(d.processed / d.total * 100)) : 0) + '%';
            box.querySelector('[data-run-message]').textContent = d.message || '';
            if (d.status === 'queued' || d.status === 'running') { if (++tries < 600) setTimeout(tick, 4000); } else { location.reload(); }
        }).catch(function () { setTimeout(tick, 8000); });
    }
    setTimeout(tick, 3000);
})();
</script>
<?php endif; ?>
