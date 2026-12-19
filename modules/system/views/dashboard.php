<?php /** @var array $cards @var array $warnings @var array $activity */ ?>
<?php foreach ($warnings as $w): ?>
    <div class="alert alert-<?= e($w['level']) ?>"><?= e($w['message']) ?><?php if (!empty($w['url'])): ?> <a href="<?= e(url($w['url'])) ?>">Ayrıntı</a><?php endif; ?></div>
<?php endforeach; ?>

<div class="stat-grid">
    <?php foreach ($cards as $c): ?>
        <a class="stat" href="<?= e(url($c['url'] ?? '#')) ?>">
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
            <tr><td><?= e(ago($a['created_at'])) ?></td><td><?= e($a['user_name'] ?? 'Sistem') ?></td><td><code><?= e($a['action']) ?></code> <?= $a['subject_id'] ? '#' . e($a['subject_id']) : '' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$activity): ?><tr><td colspan="3" class="muted">Henüz kayıt yok.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
