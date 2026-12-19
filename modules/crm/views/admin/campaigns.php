<?php /** @var array $rows @var array|null $edit @var array|null $audience @var array $counts @var bool $smsReady @var bool $hasConsents */
use Sp\Modules\Crm\Campaigns;
use Sp\Modules\Crm\Segments;
$c = $edit ?? ['id' => 0, 'name' => '', 'channel' => 'email', 'segment' => 'all', 'subject' => '', 'body' => '', 'status' => 'draft'];
$st = ['draft' => 'Taslak', 'sending' => 'Gönderiliyor', 'sent' => 'Gönderildi', 'waiting_provider' => 'SMS bağlantısı bekleniyor']; ?>
<div class="layout-2">
<section class="card">
    <h2>Toplu e-posta ve SMS</h2>
    <?php if (!$hasConsents): ?><p class="text-danger small">İleti izinleri modülü açık değil. İzin kaydı olmadan kampanya iletisi gönderilmez.</p><?php endif; ?>
    <p class="muted small">Kampanya iletileri yalnızca o kanalda ileti izni (İYS uyumlu onay) veren müşterilere gider. Her e-postanın altına iletiden çıkış bağlantısı eklenir. Metinde <b>{ad}</b> yazarsanız müşterinin adıyla değişir.</p>
    <table class="table"><thead><tr><th>Kampanya</th><th>Kitle</th><th class="right">Gönderilen</th><th>Durum</th></tr></thead><tbody>
    <?php foreach ($rows as $x): ?>
        <tr><td><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['name']) ?></strong></a><div class="muted small"><?= $x['channel'] === 'sms' ? 'SMS' : 'E-posta' ?></div></td>
            <td class="small"><?= e(Segments::LIST[$x['segment']][0] ?? $x['segment']) ?></td>
            <td class="right"><?= (int) $x['sent'] ?><?= (int) $x['total'] ? ' / ' . (int) $x['total'] : '' ?><?= (int) $x['skipped'] ? '<div class="muted small">' . (int) $x['skipped'] . ' izinsiz</div>' : '' ?></td>
            <td><span class="badge <?= $x['status'] === 'sent' ? 'ok' : '' ?>"><?= e($st[$x['status']] ?? $x['status']) ?></span></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted">Henüz kampanya yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2><?= $c['id'] ? 'Kampanya' : 'Yeni kampanya' ?></h2>
    <?php if ($c['status'] === 'draft' || $c['status'] === 'waiting_provider'): ?>
    <form class="form" method="post" action="<?= e(url('/yonetim/toplu-ileti')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <label>Ad (yalnızca panelde)<input name="name" value="<?= e($c['name']) ?>" required></label>
        <div class="grid-2">
            <label>Kanal<select name="channel"><option value="email" <?= $c['channel'] === 'email' ? 'selected' : '' ?>>E-posta</option><option value="sms" <?= $c['channel'] === 'sms' ? 'selected' : '' ?>>SMS</option></select></label>
            <label>Kitle<select name="segment"><?php foreach (Segments::LIST as $k => [$l]): ?><option value="<?= $k ?>" <?= $c['segment'] === $k ? 'selected' : '' ?>><?= e($l) ?> (<?= (int) $counts[$k] ?>)</option><?php endforeach; ?></select></label>
        </div>
        <label>E-posta konusu<input name="subject" value="<?= e($c['subject']) ?>" maxlength="190"></label>
        <label>Metin<textarea name="body" rows="8" required><?= e($c['channel'] === 'email' ? (string) $c['body'] : (string) $c['body']) ?></textarea></label>
        <button class="btn btn-primary">Taslağı kaydet</button>
    </form>
    <?php endif; ?>
    <?php if ($c['id'] && $audience): ?>
        <p class="small"><b><?= (int) $audience['allowed'] ?></b> kişiye gidecek. <?= (int) $audience['skipped'] ?> kişinin bu kanalda izni yok, onlara gönderilmez.</p>
        <?php if ($c['channel'] === 'email' && $c['status'] === 'draft'): ?>
            <form method="post" action="<?= e(url('/yonetim/toplu-ileti/' . $c['id'] . '/deneme')) ?>"><?= csrf_field() ?><button class="btn btn-light btn-sm">Kendime deneme gönder</button></form>
        <?php endif; ?>
        <?php if (in_array($c['status'], ['draft', 'waiting_provider'], true)): ?>
            <form class="form" method="post" action="<?= e(url('/yonetim/toplu-ileti/' . $c['id'] . '/gonder')) ?>">
                <?= csrf_field() ?>
                <label class="check"><input type="checkbox" name="confirm" value="1"> Metni kontrol ettim, <?= (int) $audience['allowed'] ?> kişiye gönderilsin</label>
                <button class="btn btn-primary">Gönder</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<section class="card">
    <h2>SMS firması</h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/toplu-ileti/sms-ayarlari')) ?>">
        <?= csrf_field() ?>
        <label>Firma<select name="provider"><option value="">Seçin</option><?php foreach (Campaigns::SMS_PROVIDERS as $k => $l): ?><option value="<?= $k ?>" <?= setting('sms.provider') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <?php foreach (Campaigns::SMS_FIELDS as $k => $l): ?>
            <label><?= e($l) ?><input name="<?= $k ?>" <?= $k === 'password' ? 'type="password" autocomplete="new-password" placeholder="' . (app()->settings()->secret('sms.password') !== '' ? 'Kayıtlı' : '') . '"' : 'value="' . e(setting('sms.' . $k)) . '"' ?>></label>
        <?php endforeach; ?>
        <label>Ret metni (her SMS'in sonuna)<input name="optout_text" value="<?= e(setting('sms.optout_text', 'Ret icin RET yazip gonderin')) ?>" maxlength="60"></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= setting('sms.active') === '1' ? 'checked' : '' ?>> Açık</label>
        <button class="btn btn-light">Kaydet</button>
    </form>
    <p class="muted small"><?= $smsReady ? 'SMS bağlantısı hazır.' : 'Bilgileri girin. Firmanın bağlantısı, firmanın teknik belgesiyle ilk deneme yapılarak tamamlanacak; o zamana kadar SMS kampanyaları taslak olarak bekler.' ?></p>
</section>
</aside>
</div>
