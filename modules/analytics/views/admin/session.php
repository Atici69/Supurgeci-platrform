<?php
/** @var array $s */
use Sp\Modules\Analytics\Classifier;

$base = url('/yonetim/ziyaretci-analizi');
$dur = function ($sec): string {
    $sec = (int) $sec;
    return $sec < 60 ? $sec . ' sn' : intdiv($sec, 60) . ' dk' . ($sec % 60 ? ' ' . ($sec % 60) . ' sn' : '');
};
$types = ['page_view' => ['Sayfa açtı', ''], 'view_item' => ['Ürüne baktı', 'badge-muted'], 'add_to_cart' => ['Sepete ekledi', 'badge-info'], 'remove_from_cart' => ['Sepetten çıkardı', 'badge-warn'],
    'favorite_add' => ['Favoriye ekledi', 'badge-ok'], 'favorite_remove' => ['Favoriden çıkardı', 'badge-muted'], 'favorite_login' => ['Favoriye eklemek istedi (üye girişi yoktu)', 'badge-warn'],
    'search' => ['Arama yaptı', 'badge-info'], 'begin_checkout' => ['Ödeme sayfasına geçti', 'badge-info'], 'order' => ['Sipariş oluşturdu', 'badge-ok'], 'purchase' => ['Ödeme alındı', 'badge-ok']];
$start = strtotime((string) $s['started_at']); ?>
<p><a href="<?= e($base . '?sekme=ziyaretler') ?>">‹ Ziyaretler</a></p>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Ne zaman</span><strong><?= e(date('d.m.Y H:i', $start)) ?></strong><span class="muted small"><?= e($dur($s['duration'])) ?> kaldı · <?= (int) $s['pageviews'] ?> sayfa</span></div>
    <div class="stat"><span class="stat-label">Nereden geldi</span><strong><?= e($s['source']) ?></strong><span class="muted small"><?= e(Classifier::mediumLabel((string) $s['medium'])) ?><?= $s['campaign'] !== '' ? ' · kampanya: ' . e($s['campaign']) : '' ?><?= $s['term'] !== '' ? ' · ' . e($s['term']) : '' ?></span></div>
    <div class="stat"><span class="stat-label">Konum</span><strong><?= e($s['region'] !== '' ? $s['region'] : ($s['country'] ?: 'Bilinmiyor')) ?></strong><span class="muted small"><?= e(trim($s['city'] . ($s['country'] !== '' && $s['country'] !== 'TR' ? ' · ' . $s['country'] : ''))) ?></span></div>
    <div class="stat"><span class="stat-label">Cihaz</span><strong><?= e($s['device']) ?></strong><span class="muted small"><?= e($s['os'] . ' · ' . $s['browser']) ?></span></div>
    <div class="stat"><span class="stat-label">Sonuç</span>
        <strong><?= !empty($s['order_number']) ? e($s['order_number']) : ((int) $s['cart_adds'] ? 'Sepeti bıraktı' : 'Sipariş yok') ?></strong>
        <span class="muted small"><?= !empty($s['order_number']) ? money((float) $s['grand_total']) . ' · ' . ($s['payment_status'] === 'paid' ? 'ödendi' : 'ödeme bekleniyor') : ((int) $s['is_new'] ? 'ilk ziyareti' : 'daha önce de gelmiş') ?></span></div>
</div>
<?php if (trim((string) ($s['first_name'] ?? '')) !== ''): ?>
    <p class="small">Üye: <a href="<?= e(url('/yonetim/musteriler/' . (int) $s['customer_id'])) ?>"><?= e(trim($s['first_name'] . ' ' . $s['last_name'])) ?></a></p>
<?php endif; ?>
<?php if ($s['referrer_host'] !== ''): ?><p class="small muted">Yönlendiren site: <?= e($s['referrer_host']) ?></p><?php endif; ?>
<section class="card">
    <div class="card-head"><h2>Sitede ne yaptı</h2><span class="muted small">sırasıyla</span></div>
    <div class="table-wrap"><table class="table"><thead><tr><th style="width:90px">Zaman</th><th>İşlem</th><th>Ayrıntı</th></tr></thead><tbody>
    <?php foreach ($s['events'] as $e): [$lab, $cls] = $types[$e['type']] ?? [$e['type'], 'badge-muted']; $at = strtotime((string) $e['created_at']); ?>
        <tr><td class="nowrap"><?= e(date('H:i:s', $at)) ?> <span class="muted small">+<?= e($dur($at - $start)) ?></span></td>
            <td><?= $cls !== '' ? '<span class="badge ' . $cls . '">' . e($lab) . '</span>' : e($lab) ?></td>
            <td class="small">
                <?php if ((int) $e['product_id'] > 0): ?>
                    <a href="<?= e(url('/yonetim/urunler/' . (int) $e['product_id'])) ?>"><?= e((string) ($e['product_name'] ?? ('#' . $e['product_id']))) ?></a>
                    <?= (int) $e['qty'] > 0 ? ' · ' . (int) $e['qty'] . ' adet' : '' ?><?= (float) $e['value'] > 0 ? ' · ' . money((float) $e['value']) : '' ?>
                <?php elseif ($e['type'] === 'search'): ?>"<?= e($e['meta']) ?>"
                <?php elseif (in_array($e['type'], ['order', 'purchase'], true)): ?><?= e($e['meta']) ?> · <?= money((float) $e['value']) ?>
                <?php else: ?><span class="muted"><?= e($e['path']) ?></span><?php endif; ?>
            </td></tr>
    <?php endforeach; ?>
    <?php if ($s['exit_path'] !== ''): ?><tr><td></td><td class="muted">Siteden ayrıldı</td><td class="small muted"><?= e($s['exit_path']) ?></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php if ($s['history']): ?>
<section class="card">
    <div class="card-head"><h2>Aynı ziyaretçinin diğer ziyaretleri</h2></div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Zaman</th><th>Nereden</th><th class="right">Sayfa</th><th class="right">Sepet</th><th>Sipariş</th><th></th></tr></thead><tbody>
    <?php foreach ($s['history'] as $h): ?>
        <tr><td><?= e(date('d.m.Y H:i', strtotime((string) $h['started_at']))) ?></td><td><?= e($h['source']) ?> <span class="muted small"><?= e(Classifier::mediumLabel((string) $h['medium'])) ?></span></td>
            <td class="right"><?= (int) $h['pageviews'] ?></td><td class="right"><?= (int) $h['cart_adds'] ?></td><td><?= (int) $h['order_id'] ? 'var' : '' ?></td>
            <td><a href="<?= e($base . '/ziyaret/' . (int) $h['id']) ?>">Ayrıntı</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
