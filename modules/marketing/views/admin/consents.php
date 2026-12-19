<?php /** @var array $rows @var array $counts @var int $pending @var array $iys @var bool $hasPassword @var bool $active @var array|null $test */
use Sp\Modules\Marketing\Consents; ?>
<div class="layout-2">
<section class="card">
    <h2>İleti izinleri</h2>
    <div class="stats">
        <?php foreach (Consents::CHANNELS as $k => $v): ?><div class="stat"><span class="muted small"><?= e($v) ?> onayı</span><b><?= (int) $counts[$k] ?></b></div><?php endforeach; ?>
        <div class="stat"><span class="muted small">İYS'ye bildirilecek</span><b><?= (int) $pending ?></b></div>
    </div>
    <p class="muted small">Kampanya e-postası ve SMS yalnızca onayı olan kişilere gönderilir. Sipariş ve kargo bildirimleri ticari ileti sayılmadığı için onay gerektirmez.
        Her iletinin altında "iletileri durdur" bağlantısı bulunur, her onay ve ret tarihi, kaynağı ve IP adresiyle saklanır.</p>
    <form class="filters" method="get">
        <input name="q" value="<?= e((string) ($_GET['q'] ?? '')) ?>" placeholder="E-posta veya telefon ara">
        <select name="kanal"><option value="">Tüm kanallar</option><?php foreach (Consents::CHANNELS as $k => $v): ?><option value="<?= $k ?>" <?= ($_GET['kanal'] ?? '') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
        <button class="btn btn-ghost btn-sm">Ara</button> <a class="btn btn-ghost btn-sm" href="<?= e(url('/yonetim/ileti-izinleri/disa-aktar')) ?>">CSV indir</a>
    </form>
    <table class="table"><thead><tr><th>Alıcı</th><th>Kanal</th><th>Durum</th><th>Kaynak</th><th>İYS</th></tr></thead><tbody>
    <?php foreach ($rows as $x): ?>
        <tr><td><?= e($x['recipient']) ?><div class="muted small"><?= e(date('d.m.Y H:i', strtotime((string) $x['given_at']))) ?></div></td>
            <td><?= e(Consents::CHANNELS[$x['channel']] ?? $x['channel']) ?></td>
            <td><span class="badge <?= $x['status'] === 'ON' ? 'ok' : 'muted' ?>"><?= $x['status'] === 'ON' ? 'Onay' : 'Ret' ?></span></td>
            <td class="small"><?= e(Consents::SOURCES[$x['source']] ?? $x['source']) ?></td>
            <td class="small"><?= e(['pending' => 'Sırada', 'sent' => 'Bildirildi', 'error' => 'Hata', 'skipped' => 'İYS kaynaklı'][$x['iys_status']] ?? $x['iys_status']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Henüz izin kaydı yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2>İYS bağlantısı</h2>
    <?php if ($test): ?><p class="<?= $test['ok'] ? 'text-ok' : 'muted' ?> small"><?= e($test['message']) ?></p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('/yonetim/ileti-izinleri/iys')) ?>">
        <?= csrf_field() ?>
        <?php foreach (Consents::IYS_FIELDS as $k => $label): ?>
            <label><?= e($label) ?><input name="<?= $k ?>" <?= $k === 'password' ? 'type="password" autocomplete="new-password" placeholder="' . ($hasPassword ? 'Kayıtlı (değiştirmek için yazın)' : '') . '"' : 'value="' . e($iys[$k]) . '"' ?>></label>
        <?php endforeach; ?>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $active ? 'checked' : '' ?>> İzinleri İYS'ye kendiliğinden bildir</label>
        <button class="btn btn-primary">Kaydet</button>
    </form>
    <p class="muted small">İYS numarası ve marka kodu İYS'ye kayıt olunca verilir. API kullanıcısı İYS panelinden oluşturulur.</p>
</section>
<section class="card">
    <h2>Elle izin kaydı</h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/ileti-izinleri')) ?>">
        <?= csrf_field() ?>
        <label>E-posta veya cep telefonu<input name="recipient" required></label>
        <div class="grid-2">
            <label>Kanal<select name="channel"><?php foreach (Consents::CHANNELS as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
            <label>Durum<select name="status"><option value="OFF">Ret (iletileri durdur)</option><option value="ON">Onay</option></select></label>
        </div>
        <button class="btn btn-ghost">Kaydet</button>
    </form>
    <p class="muted small">Onayı yalnızca kişinin yazılı izni varsa girin, örneğin imzalı bir formla.</p>
</section>
</aside>
</div>
