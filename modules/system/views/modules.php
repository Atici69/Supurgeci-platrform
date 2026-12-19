<?php /** @var array $list */ ?>
<div class="toolbar">
    <p class="muted">Modüller birbirinden bağımsız kurulur, kapatılır ve güncellenir. Kapatılan modülün verisi korunur; kaldırmak verisini siler.</p>
    <form method="post" action="<?= e(url('/yonetim/moduller/guncelle')) ?>"><?= csrf_field() ?><button class="btn">Veritabanı güncellemelerini uygula</button></form>
</div>
<div class="module-grid">
<?php foreach ($list as $row): $m = $row['m']; ?>
    <article class="card module module-<?= e($row['state']) ?>">
        <div class="module-head">
            <h3><?= e($m->name) ?></h3>
            <span class="badge badge-<?= $row['state'] === 'enabled' ? 'ok' : ($row['state'] === 'disabled' ? 'warn' : 'muted') ?>">
                <?= ['enabled' => 'Açık', 'disabled' => 'Kapalı', 'available' => 'Kurulu değil'][$row['state']] ?></span>
        </div>
        <p class="muted"><?= e($m->description) ?></p>
        <p class="small">Sürüm <?= e($m->version) ?><?= $row['installed_version'] && $row['installed_version'] !== $m->version ? ' · kurulu ' . e($row['installed_version']) : '' ?>
            <?php if ($m->modules): ?> · Gerekli: <?= e(implode(', ', array_keys($m->modules))) ?><?php endif; ?></p>
        <?php if ($row['update']): ?><p class="alert alert-warning small">Yeni sürüm hazır. "Veritabanı güncellemelerini uygula" ile güncelleyin.</p><?php endif; ?>
        <div class="module-actions">
            <?php if ($row['state'] !== 'enabled'): ?>
                <form method="post" action="<?= e(url('/yonetim/moduller/' . $m->slug . '/kur')) ?>"><?= csrf_field() ?><button class="btn btn-primary"><?= $row['state'] === 'disabled' ? 'Aç' : 'Kur' ?></button></form>
            <?php elseif (!$m->required): ?>
                <form method="post" action="<?= e(url('/yonetim/moduller/' . $m->slug . '/kapat')) ?>"><?= csrf_field() ?><button class="btn" <?= $row['dependents'] ? 'disabled title="Bağlı modüller: ' . e(implode(', ', $row['dependents'])) . '"' : '' ?>>Kapat</button></form>
            <?php else: ?><span class="small muted">Zorunlu modül</span><?php endif; ?>
            <?php if ($row['state'] !== 'available' && !$m->required): ?>
                <details class="danger-zone"><summary>Kaldır</summary>
                    <form method="post" action="<?= e(url('/yonetim/moduller/' . $m->slug . '/kaldir')) ?>"><?= csrf_field() ?>
                        <p class="small">Modülün tabloları ve verisi silinir. Onay için <strong><?= e($m->slug) ?></strong> yazın.</p>
                        <input name="onay" autocomplete="off"><button class="btn btn-danger">Kalıcı olarak kaldır</button></form>
                </details>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
</div>
