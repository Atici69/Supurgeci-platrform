<?php /** @var array $rows @var string $current @var bool $active @var string $auto @var array $recent @var int $missing */
$st = ['pending' => 'Bekliyor', 'issued' => 'Kesildi', 'failed' => 'Hata', 'cancelled' => 'İptal']; ?>
<p class="help">Entegratörünüzle anlaşınca bilgileri girip entegratörü seçin ve açın. Otomatik kesim açıksa ödemesi alınan (ya da kargoya verilen) siparişin faturası
    kendiliğinden kesilir, müşteriye "Faturanız hazır" e-postası gider ve sipariş sayfasında indirilebilir. Bağlantı açık değilken faturayı entegratör panelinden kesip
    PDF'ini sipariş ekranından yükleyebilirsiniz; müşteriye yine kendiliğinden bildirilir.</p>
<div class="layout-2">
<div>
    <?php foreach ($rows as $row): $p = $row['p']; ?>
    <section class="card">
        <div class="card-head"><h2><?= e($p->label()) ?></h2><span><?= $current === $row['code'] && $active ? '<span class="badge badge-ok">Kullanımda</span>' : '' ?>
            <?= $p->ready() ? '' : ' <span class="badge badge-warn">Teknik belge bekleniyor</span>' ?></span></div>
        <form class="form" method="post" action="<?= e(url('/yonetim/e-fatura/entegrator/' . $row['code'])) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="grid-2">
            <?php foreach ($p->fields() as $f): $v = (string) ($row['config'][$f['key']] ?? ''); ?>
                <?php if ($f['type'] === 'bool'): ?><label class="check"><input type="checkbox" name="f_<?= e($f['key']) ?>" value="1" <?= $v === '1' ? 'checked' : '' ?>> <?= e($f['label']) ?></label>
                <?php elseif ($f['type'] === 'secret'): ?><label><?= e($f['label']) ?><input type="password" name="f_<?= e($f['key']) ?>" placeholder="<?= $v !== '' ? 'Kayıtlı (değiştirmek için yazın)' : '' ?>" autocomplete="new-password"></label>
                <?php else: ?><label><?= e($f['label']) ?><input name="f_<?= e($f['key']) ?>" value="<?= e($v) ?>"><?php if (!empty($f['help'])): ?><small class="muted"><?= e($f['help']) ?></small><?php endif; ?></label><?php endif; ?>
            <?php endforeach; ?>
            </div>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button>
                <button class="btn" formaction="<?= e(url('/yonetim/e-fatura/entegrator/' . $row['code'] . '/dene')) ?>">Bağlantıyı dene</button></div>
        </form>
    </section>
    <?php endforeach; ?>
</div>
<aside>
    <section class="card">
        <h2>Ayarlar</h2>
        <form class="form" method="post" action="<?= e(url('/yonetim/e-fatura/ayarlar')) ?>">
            <?= csrf_field() ?>
            <label>Kullanılan entegratör<select name="provider"><option value="">— Seçin —</option>
                <?php foreach ($rows as $row): ?><option value="<?= e($row['code']) ?>" <?= $current === $row['code'] ? 'selected' : '' ?>><?= e($row['p']->label()) ?></option><?php endforeach; ?></select></label>
            <label class="check"><input type="checkbox" name="active" value="1" <?= $active ? 'checked' : '' ?>> E-fatura bağlantısı açık</label>
            <label>Otomatik fatura<select name="auto">
                <option value="off" <?= $auto === 'off' ? 'selected' : '' ?>>Kapalı (sipariş ekranından kesilir)</option>
                <option value="paid" <?= $auto === 'paid' ? 'selected' : '' ?>>Ödeme alınınca</option>
                <option value="shipped" <?= $auto === 'shipped' ? 'selected' : '' ?>>Kargoya verilince</option></select></label>
            <label>Kargo bedeli KDV oranı (%)<input name="shipping_vat" value="<?= e(setting('invoice.shipping_vat', '20')) ?>" inputmode="numeric"></label>
            <label class="check"><input type="checkbox" name="notify" value="1" <?= setting('invoice.notify', '1') === '1' ? 'checked' : '' ?>> Fatura hazır olunca müşteriye e-posta gönder</label>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
        </form>
    </section>
    <section class="card">
        <h2>Son faturalar</h2>
        <?php if ($missing): ?><p class="small">Ödenmiş ama faturası olmayan sipariş: <strong><?= $missing ?></strong></p><?php endif; ?>
        <?php if (!$recent): ?><p class="muted small">Henüz fatura yok.</p><?php else: ?>
        <table class="table"><tbody>
        <?php foreach ($recent as $i): ?>
            <tr><td><a href="<?= e(url('/yonetim/siparisler/' . $i['order_id'])) ?>"><?= e((string) $i['order_number']) ?></a><div class="muted small"><?= e($i['number']) ?></div></td>
                <td class="small"><?= e($st[$i['status']] ?? $i['status']) ?><?= $i['status'] === 'failed' ? '<div class="text-danger">' . e(mb_substr((string) $i['error'], 0, 120)) . '</div>' : '' ?></td>
                <td><?= $i['pdf_path'] !== '' ? '<a href="' . e(url('/yonetim/e-fatura/pdf/' . $i['id'])) . '" target="_blank">PDF</a>' : '' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
</aside>
</div>
