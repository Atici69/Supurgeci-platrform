<?php /** @var array $rows @var int $days */ ?>
<section class="card">
    <h2>Çöp kutusu</h2>
    <p class="muted small">Panelden silinen ürünler fotoğraf, varyant ve kategori bağlantılarıyla birlikte burada <?= (int) $days ?> gün saklanır ve aynı adresle geri getirilebilir. Süre dolunca kendiliğinden silinir.</p>
    <table class="table"><thead><tr><th>Ürün</th><th>Stok kodu</th><th>Silinme</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $t): ?>
        <tr><td><strong><?= e($t['name']) ?></strong></td><td><code><?= e($t['sku']) ?></code></td><td class="small"><?= e(date('d.m.Y H:i', strtotime((string) $t['created_at']))) ?></td>
            <td class="right nowrap"><form method="post" action="<?= e(url('/yonetim/cop-kutusu/' . $t['id'] . '/geri')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-primary btn-sm">Geri getir</button></form>
                <form method="post" action="<?= e(url('/yonetim/cop-kutusu/' . $t['id'] . '/sil')) ?>" class="inline" onsubmit="return confirm('Kalıcı olarak silinsin mi? Geri alınamaz.')"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Kalıcı sil</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Çöp kutusu boş.</td></tr><?php endif; ?>
    </tbody></table>
</section>
