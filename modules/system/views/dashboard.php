<?php /** @var array $cards @var array $warnings @var array $activity */
// kart simgesi kart adresinden seçilir; renkler sırayla dört yumuşak tonda döner
$paths = ['cart' => 'M6 6h15l-1.5 9h-12zM6 6 5 3H2M9 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm9 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2z', 'box' => 'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
    'chart' => 'M4 19V5M4 19h16M8 15l3-4 3 2 5-6', 'image' => 'M4 5h16v14H4zM4 15l4-4 5 5 3-3 4 4M15 9h.01', 'return' => 'M9 14 4 9l5-5M4 9h11a5 5 0 0 1 0 10h-3',
    'upload' => 'M12 16V4M7 9l5-5 5 5M4 20h16', 'chat' => 'M4 5h16v11H8l-4 4z', 'tag' => 'M3 12V3h9l9 9-9 9zM7.5 7.5h.01', 'dot' => 'M12 12m-3 0a3 3 0 1 0 6 0 3 3 0 1 0-6 0'];
$pick = function (string $u) {
    foreach (['siparis' => 'cart', 'iade' => 'return', 'kar' => 'chart', 'gorsel' => 'image', 'aktarim' => 'upload', 'soru' => 'chat', 'robotunu' => 'return', 'kupon' => 'tag', 'urun' => 'box'] as $k => $v) {
        if (str_contains($u, $k)) { return $v; }
    }
    return 'dot';
};
$labels = ['auth.login' => 'Panele giriş yapıldı', 'auth.logout' => 'Panelden çıkış yapıldı', 'product.created' => 'Ürün eklendi', 'product.updated' => 'Ürün güncellendi', 'product.deleted' => 'Ürün silindi',
    'order.status' => 'Sipariş durumu değişti', 'settings.updated' => 'Ayarlar kaydedildi', 'import.run' => 'Ürün aktarımı çalıştı', 'slider.saved' => 'Slider kaydedildi'];
?>
<?php foreach ($warnings as $w): ?>
    <div class="alert alert-<?= e($w['level']) ?>"><?= e($w['message']) ?><?php if (!empty($w['url'])): ?> <a href="<?= e(url($w['url'])) ?>">Ayrıntı</a><?php endif; ?></div>
<?php endforeach; ?>

<div class="stat-grid">
    <?php foreach (array_values($cards) as $i => $c): $ic = $pick((string) ($c['url'] ?? '')); ?>
        <a class="stat tone-<?= $i % 4 ?>" href="<?= e(url($c['url'] ?? '#')) ?>" style="--i:<?= $i ?>">
            <span class="stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $paths[$ic] ?>"/></svg></span>
            <span class="stat-label"><?= e($c['label']) ?></span>
            <span class="stat-value"><?= e($c['value']) ?></span>
            <?php if (!empty($c['hint'])): ?><span class="stat-hint <?= e($c['tone'] ?? '') ?>"><?= e($c['hint']) ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
    <?php if (!$cards): ?><p class="muted">Modüller kuruldukça burada satış, sipariş ve katalog özetleri görünecek.</p><?php endif; ?>
</div>

<section class="card">
    <div class="card-head"><h2>Son işlemler</h2><a href="<?= e(url('/yonetim/sistem/islem-gecmisi')) ?>">Tümü</a></div>
    <table class="table">
        <thead><tr><th>Ne zaman</th><th>Kim</th><th>İşlem</th></tr></thead>
        <tbody>
        <?php foreach ($activity as $a): ?>
            <tr><td><?= e(ago($a['created_at'])) ?></td><td><?= e($a['user_name'] ?? 'Sistem') ?></td><td><?= isset($labels[$a['action']]) ? e($labels[$a['action']]) : '<code>' . e($a['action']) . '</code>' ?> <?= $a['subject_id'] ? '<span class="muted">#' . e($a['subject_id']) . '</span>' : '' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$activity): ?><tr><td colspan="3" class="muted">Henüz kayıt yok.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
