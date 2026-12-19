<?php /** @var array $keys @var array $hooks @var array $scopes @var array $events @var ?string $newToken @var ?string $newSecret */ ?>
<?php if ($newToken): ?><div class="alert alert-success">Yeni API anahtarı (bir daha gösterilmeyecek): <code class="copy"><?= e($newToken) ?></code></div><?php endif; ?>
<?php if ($newSecret): ?><div class="alert alert-success">Webhook imza anahtarı (bir daha gösterilmeyecek): <code class="copy"><?= e($newSecret) ?></code></div><?php endif; ?>

<section class="card">
    <div class="card-head"><h2>REST API anahtarları</h2><a href="<?= e(url('/api/v1')) ?>" target="_blank">API belgesi ↗</a></div>
    <p class="muted small">İstekte başlık: <code>Authorization: Bearer sp_…</code>. Uç noktalar: <code>/api/v1/…</code></p>
    <table class="table">
        <thead><tr><th>Ad</th><th>Önek</th><th>Yetkiler</th><th>Sınır/dk</th><th>Son kullanım</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($keys as $k): ?>
            <tr class="<?= $k['active'] ? '' : 'is-muted' ?>"><td><?= e($k['name']) ?></td><td><code><?= e($k['token_prefix']) ?>…</code></td><td class="small"><?= e($k['scopes']) ?></td>
                <td><?= (int) $k['rate_limit'] ?></td><td><?= e(ago($k['last_used_at'])) ?></td>
                <td class="right"><?php if ($k['active']): ?><form method="post" action="<?= e(url('/yonetim/entegrasyonlar/api-anahtari/' . $k['id'] . '/iptal')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Anahtar iptal edilsin mi? Bu anahtarı kullanan entegrasyonlar çalışmaz.">İptal et</button></form><?php else: ?>İptal edildi<?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <details><summary class="btn">Yeni anahtar</summary>
        <form class="form" method="post" action="<?= e(url('/yonetim/entegrasyonlar/api-anahtari')) ?>"><?= csrf_field() ?>
            <div class="grid-2"><label>Ad<input name="name" required placeholder="ör. Trendyol entegrasyonu"></label><label>Dakikada istek sınırı<input name="rate_limit" value="120"></label></div>
            <fieldset><legend>Yetkiler</legend><?php foreach ($scopes as $s => $l): ?><label class="check"><input type="checkbox" name="scopes[<?= e($s) ?>]" value="1"> <?= e($l) ?> <code class="small"><?= e($s) ?></code></label><?php endforeach; ?></fieldset>
            <button class="btn btn-primary">Oluştur</button></form>
    </details>
</section>

<section class="card">
    <h2>Webhook'lar</h2>
    <p class="muted small">Olay olduğunda adresinize imzalı JSON gönderilir: <code>X-Supurgeci-Signature: sha256=HMAC(gövde, anahtar)</code>. Başarısız gönderimler 6 kez yeniden denenir.</p>
    <table class="table">
        <thead><tr><th>Adres</th><th>Olaylar</th><th>Son yanıt</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($hooks as $h): ?>
            <tr><td><?= e($h['url']) ?></td><td class="small"><?= e($h['events']) ?></td><td><?= $h['last_status'] ? e($h['last_status']) . ' · ' . e(ago($h['last_sent_at'])) : '—' ?></td>
                <td class="right"><form method="post" action="<?= e(url('/yonetim/entegrasyonlar/webhook/' . $h['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Webhook silinsin mi?">Sil</button></form></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <details><summary class="btn">Yeni webhook</summary>
        <form class="form" method="post" action="<?= e(url('/yonetim/entegrasyonlar/webhook')) ?>"><?= csrf_field() ?>
            <label>Adres (https)<input name="url" type="url" required placeholder="https://"></label>
            <fieldset><legend>Olaylar</legend><div class="grid-3"><?php foreach ($events as $ev): ?><label class="check"><input type="checkbox" name="events[<?= e($ev) ?>]" value="1"> <code><?= e($ev) ?></code></label><?php endforeach; ?></div></fieldset>
            <button class="btn btn-primary">Ekle</button></form>
    </details>
</section>
