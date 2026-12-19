<?php /** @var array $rows */ ?>
<section class="card">
    <h2>Yeni yönlendirme</h2>
    <form class="form grid-4" method="post" action="<?= e(url('/yonetim/yonlendirmeler')) ?>"><?= csrf_field() ?>
        <label>Eski adres (yol)<input name="source" placeholder="/eski-urun-adresi" required></label>
        <label>Yeni adres<input name="target" placeholder="/urun/yeni-adres" required></label>
        <label>Tür<select name="status"><option value="301">301 Kalıcı</option><option value="302">302 Geçici</option></select></label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
    </form>
    <p class="small muted">FriSay'den taşınan ürün, kategori ve sayfa adresleri veri taşıma sırasında buraya otomatik eklenir.</p>
</section>
<section class="card"><table class="table">
    <thead><tr><th>Eski</th><th>Yeni</th><th>Tür</th><th>Kullanım</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td><code><?= e($r['source']) ?></code></td><td><code><?= e($r['target']) ?></code></td><td><?= (int) $r['status'] ?></td><td><?= (int) $r['hits'] ?></td>
            <td class="right"><form method="post" action="<?= e(url('/yonetim/yonlendirmeler/' . $r['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Silinsin mi?">Sil</button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></section>
<?= $this->insert('system::pagination', get_defined_vars()) ?>
