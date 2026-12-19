<?php /** @var array $rows @var string $auto @var bool $autoCreate @var array $recent @var int $failed */
$st = ['pending' => 'Bekliyor', 'created' => 'Oluşturuldu', 'in_transit' => 'Yolda', 'delivered' => 'Teslim edildi', 'returned' => 'İade', 'failed' => 'Hata', 'cancelled' => 'İptal']; ?>
<p class="help">Firmayla API anlaşması yaptıktan sonra bilgileri girip "Aktif"i işaretleyin. Otomatik gönderi açıksa ödemesi alınan siparişin kargo kaydı kendiliğinden oluşturulur,
    takip numarası müşteriye e-postayla gider ve teslim durumu saatte bir sorgulanır. API'si açık olmayan firmada takip numarası siparişe elle girilir; müşteriye yine kendiliğinden bildirilir.</p>
<div class="layout-2">
<div>
    <?php foreach ($rows as $row): $p = $row['p']; ?>
    <section class="card">
        <div class="card-head"><h2><?= e($p->label()) ?></h2>
            <span><?= $row['active'] ? '<span class="badge badge-ok">Aktif</span>' : '<span class="badge">Kapalı</span>' ?>
                <?= $p->ready() ? '' : ' <span class="badge badge-warn" title="Bağlantı kodu firmanın teknik belgesiyle tamamlanacak">Teknik belge bekleniyor</span>' ?></span></div>
        <form class="form" method="post" action="<?= e(url('/yonetim/kargo/firma/' . $row['code'])) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="grid-2">
            <?php foreach ($p->fields() as $f): $v = (string) ($row['config'][$f['key']] ?? ''); ?>
                <?php if ($f['type'] === 'bool'): ?>
                    <label class="check"><input type="checkbox" name="f_<?= e($f['key']) ?>" value="1" <?= $v === '1' ? 'checked' : '' ?>> <?= e($f['label']) ?></label>
                <?php elseif ($f['type'] === 'secret'): ?>
                    <label><?= e($f['label']) ?><input type="password" name="f_<?= e($f['key']) ?>" placeholder="<?= $v !== '' ? 'Kayıtlı (değiştirmek için yazın)' : '' ?>" autocomplete="new-password"></label>
                <?php else: ?>
                    <label><?= e($f['label']) ?><input name="f_<?= e($f['key']) ?>" value="<?= e($v) ?>"></label>
                <?php endif; ?>
            <?php endforeach; ?>
            </div>
            <label class="check"><input type="checkbox" name="active" value="1" <?= $row['active'] ? 'checked' : '' ?>> Aktif</label>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button>
                <button class="btn" formaction="<?= e(url('/yonetim/kargo/firma/' . $row['code'] . '/dene')) ?>">Bağlantıyı dene</button></div>
        </form>
    </section>
    <?php endforeach; ?>
</div>
<aside>
    <section class="card">
        <h2>Otomatik gönderi</h2>
        <form class="form" method="post" action="<?= e(url('/yonetim/kargo/ayarlar')) ?>">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="auto_create" value="1" <?= $autoCreate ? 'checked' : '' ?>> Ödeme alınınca kargo kaydını kendiliğinden oluştur</label>
            <label>Kullanılacak firma<select name="auto_carrier"><option value="">— Seçin —</option>
                <?php foreach ($rows as $row): ?><option value="<?= e($row['code']) ?>" <?= $auto === $row['code'] ? 'selected' : '' ?>><?= e($row['p']->label()) ?><?= $row['active'] ? '' : ' (kapalı)' ?></option><?php endforeach; ?></select></label>
            <h3>Gönderici bilgileri</h3>
            <label>Ad / unvan<input name="sender_name" value="<?= e(setting('shipping.sender_name')) ?>"></label>
            <label>Telefon<input name="sender_phone" value="<?= e(setting('shipping.sender_phone')) ?>"></label>
            <label>Adres<input name="sender_address" value="<?= e(setting('shipping.sender_address')) ?>"></label>
            <div class="grid-2"><label>İlçe<input name="sender_district" value="<?= e(setting('shipping.sender_district')) ?>"></label>
                <label>İl<input name="sender_city" value="<?= e(setting('shipping.sender_city')) ?>"></label></div>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
        </form>
    </section>
    <section class="card">
        <h2>Son gönderiler<?= $failed ? ' <span class="badge badge-err">' . $failed . ' hata</span>' : '' ?></h2>
        <?php if (!$recent): ?><p class="muted small">Henüz otomatik gönderi yok.</p><?php else: ?>
        <table class="table"><tbody>
        <?php foreach ($recent as $s): ?>
            <tr><td><a href="<?= e(url('/yonetim/siparisler/' . $s['order_id'])) ?>"><?= e((string) $s['number']) ?></a><div class="muted small"><?= e(Sp\Modules\Shipping\Module::label($s['carrier'])) ?></div></td>
                <td class="small"><?= e($st[$s['status']] ?? $s['status']) ?><?= $s['tracking_number'] !== '' ? '<div class="muted">' . e($s['tracking_number']) . '</div>' : '' ?>
                    <?= $s['status'] === 'failed' ? '<div class="text-danger">' . e(mb_substr((string) $s['error'], 0, 140)) . '</div>' : '' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
</aside>
</div>
