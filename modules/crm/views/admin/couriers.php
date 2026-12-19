<?php /** @var array $rows @var array|null $edit */
$k = $edit ?? ['id' => 0, 'name' => '', 'phone' => '', 'active' => 1]; ?>
<div class="layout-2">
<section class="card">
    <h2>Kuryeler</h2>
    <p class="muted small">Her kuryenin kendine ait gizli bir bağlantısı vardır. Bağlantıyı kuryenin telefonuna gönderin; kurye giriş yapmadan kendisine atanan siparişleri görür, "Yola çıktım" ve "Teslim ettim" der. Bağlantıyı başkasıyla paylaşmayın.</p>
    <table class="table"><thead><tr><th>Kurye</th><th class="right">Açık teslimat</th><th>Bağlantı</th></tr></thead><tbody>
    <?php foreach ($rows as $x): ?>
        <tr><td><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['name']) ?></strong></a><?= !$x['active'] ? ' <span class="badge">Kapalı</span>' : '' ?><div class="muted small"><?= e($x['phone']) ?></div></td>
            <td class="right"><?= (int) $x['open'] ?></td>
            <td class="small"><input readonly value="<?= e(url('/kurye/' . $x['token'])) ?>" onclick="this.select()"></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="3" class="muted">Henüz kurye yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2><?= $k['id'] ? 'Kuryeyi düzenle' : 'Kurye ekle' ?></h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/kuryeler')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
        <label>Ad<input name="name" value="<?= e($k['name']) ?>" required></label>
        <label>Telefon<input name="phone" value="<?= e($k['phone']) ?>"></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $k['active'] ? 'checked' : '' ?>> Açık (kapatınca bağlantı çalışmaz)</label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($k['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
    </form>
</section>
</aside>
</div>
