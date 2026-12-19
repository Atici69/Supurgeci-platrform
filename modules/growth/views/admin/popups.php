<?php /** @var array $rows @var array|null $edit */
$p = $edit ?? ['id' => 0, 'title' => '', 'body' => '', 'image' => '', 'button_text' => '', 'button_url' => '', 'pages' => 'all', 'delay_seconds' => 5, 'frequency' => 'day', 'starts_at' => null, 'ends_at' => null, 'active' => 1];
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : '';
$pages = ['all' => 'Bütün sayfalar', 'home' => 'Ana sayfa', 'product' => 'Ürün sayfaları', 'cart' => 'Sepet'];
$freq = ['day' => 'Günde bir kez', 'session' => 'Her ziyarette bir kez', 'once' => 'Yalnızca bir kez']; ?>
<div class="layout-2">
<section class="card">
    <h2>Süreli pop-up</h2>
    <p class="muted small">Belirlediğiniz tarihler arasında ve seçtiğiniz sayfalarda, birkaç saniye sonra açılır. Aynı kişiye seçtiğiniz sıklıktan fazla gösterilmez. Ödeme ve hesap sayfalarında hiç açılmaz.</p>
    <table class="table"><thead><tr><th>Başlık</th><th>Sayfa</th><th>Tarih</th></tr></thead><tbody>
    <?php foreach ($rows as $x): $live = $x['active'] && (!$x['starts_at'] || $x['starts_at'] <= date('Y-m-d H:i:s')) && (!$x['ends_at'] || $x['ends_at'] > date('Y-m-d H:i:s')); ?>
        <tr><td><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['title']) ?></strong></a> <span class="badge <?= $live ? 'ok' : '' ?>"><?= $live ? 'Yayında' : 'Yayında değil' ?></span></td>
            <td class="small"><?= e($pages[$x['pages']] ?? $x['pages']) ?></td>
            <td class="small"><?= $x['starts_at'] ? e(date('d.m H:i', strtotime((string) $x['starts_at']))) : '…' ?> – <?= $x['ends_at'] ? e(date('d.m H:i', strtotime((string) $x['ends_at']))) : '…' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="3" class="muted">Henüz pop-up yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2><?= $p['id'] ? 'Pop-up düzenle' : 'Pop-up oluştur' ?></h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/popuplar')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <label>Başlık<input name="title" value="<?= e($p['title']) ?>" required maxlength="160"></label>
        <label>Metin<textarea name="body" rows="3"><?= e(strip_tags((string) $p['body'])) ?></textarea></label>
        <label>Görsel (isteğe bağlı)<input type="file" name="image" accept="image/*"></label>
        <?php if ($p['image'] !== ''): ?><label class="check"><input type="checkbox" name="remove_image" value="1"> Görseli kaldır</label><?php endif; ?>
        <div class="grid-2">
            <label>Düğme yazısı<input name="button_text" value="<?= e($p['button_text']) ?>" maxlength="60" placeholder="ör. Fırsatı gör"></label>
            <label>Düğme bağlantısı<input name="button_url" value="<?= e($p['button_url']) ?>" placeholder="/kampanyalar"></label>
            <label>Sayfa<select name="pages"><?php foreach ($pages as $k => $l): ?><option value="<?= $k ?>" <?= $p['pages'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Kaç saniye sonra<input name="delay_seconds" value="<?= (int) $p['delay_seconds'] ?>" inputmode="numeric"></label>
            <label>Başlangıç<input type="datetime-local" name="starts_at" value="<?= e($dt($p['starts_at'])) ?>"></label>
            <label>Bitiş<input type="datetime-local" name="ends_at" value="<?= e($dt($p['ends_at'])) ?>"></label>
        </div>
        <label>Sıklık<select name="frequency"><?php foreach ($freq as $k => $l): ?><option value="<?= $k ?>" <?= $p['frequency'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $p['active'] ? 'checked' : '' ?>> Açık</label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($p['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
    </form>
</section>
</aside>
</div>
