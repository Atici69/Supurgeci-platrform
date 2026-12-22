<?php /** @var \Sp\Modules\Marketplace\Connector $c @var string $code @var array $config @var bool $active @var array $rules @var array $listings @var string $filter @var int $noBarcode @var array $logs @var array $orders @var bool $importerOn @var array $bb @var bool $bbCapable */
$st = ['linked' => 'Gönderilmedi', 'synced' => 'Güncel', 'error' => 'Hata']; ?>
<div class="toolbar">
    <a class="btn btn-ghost" href="<?= e(url('/yonetim/pazaryeri')) ?>">‹ Pazaryerleri</a>
    <form method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code . '/bagla')) ?>"><?= csrf_field() ?><button class="btn">Barkodlu ürünleri bağla</button></form>
    <form method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code . '/gonder')) ?>"><?= csrf_field() ?><button class="btn btn-primary" <?= $active ? '' : 'disabled' ?>>Fiyat ve stokları gönder</button></form>
    <form method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code . '/siparisler')) ?>"><?= csrf_field() ?><button class="btn" <?= $active ? '' : 'disabled' ?>>Siparişleri şimdi al</button></form>
    <?php if ($importerOn): ?><form method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code . '/urunleri-cek')) ?>"><?= csrf_field() ?><button class="btn btn-ghost" <?= $active ? '' : 'disabled' ?>>Mağazamdaki ürünleri siteye aktar</button></form><?php endif; ?>
</div>
<?php if ($c->status() === 'pending'): ?><p class="help"><?= e($c->label()) ?> bağlantısı, pazaryerinin teknik belgesi ve test hesabıyla tamamlanacak. Bilgileri şimdiden girebilir, ürünleri bağlayabilirsiniz.</p>
<?php elseif ($c->status() === 'untested'): ?><p class="help">Bu bağlantı pazaryerinin güncel teknik belgesine göre yazıldı. Bilgileri girip "Bağlantıyı dene"ye basın; ilk gönderimde sonuçları buradan kontrol edin.</p><?php endif; ?>
<div class="layout-2">
<div>
    <section class="card">
        <div class="card-head"><h2>Bağlı ürünler</h2><span class="small"><a href="?">Tümü</a> · <a href="?durum=error">Hatalı</a> · <a href="?durum=linked">Gönderilmedi</a><?= $bbCapable ? ' · <a href="?durum=buybox">Buybox başkasında</a>' : '' ?></span></div>
        <?php if ($noBarcode): ?><p class="small text-danger"><?= $noBarcode ?> aktif ürünün barkodu yok; pazaryerleri barkodla eşleştirdiği için bu ürünler bağlanamaz.</p><?php endif; ?>
        <div class="table-wrap"><table class="table"><thead><tr><th>Ürün</th><th>Barkod</th><th class="right">Site fiyatı</th><th class="right">Gönderilen</th><th class="right">Stok</th><th>Durum</th><?php if ($bbCapable && $bb['enabled']): ?><th>Buybox</th><?php endif; ?><th></th></tr></thead><tbody>
        <?php foreach ($listings as $l): ?>
            <tr><td><a href="<?= e(url('/yonetim/urunler/' . $l['product_id'])) ?>"><?= e($l['name']) ?></a></td><td class="small"><?= e($l['barcode']) ?></td>
                <td class="right"><?= e(money((float) $l['price'])) ?></td><td class="right"><?= (float) $l['last_price'] > 0 ? e(money((float) $l['last_price'])) : '—' ?></td>
                <td class="right"><?= (int) $l['last_stock'] ?></td>
                <td class="small"><?= e($st[$l['status']] ?? $l['status']) ?><?= $l['dirty'] && $l['status'] !== 'linked' ? ' <span class="muted">(bekliyor)</span>' : '' ?>
                    <?= $l['status'] === 'error' ? '<div class="text-danger">' . e(mb_substr((string) $l['error'], 0, 160)) . '</div>' : '' ?></td>
                <?php if ($bbCapable && $bb['enabled']): ?>
                <td class="small" style="min-width:210px">
                    <?php if ((int) $l['buybox_order'] === 1): ?><span class="badge badge-ok">Bizde</span>
                    <?php elseif ((int) $l['buybox_order'] > 1): ?><span class="badge badge-err"><?= (int) $l['buybox_order'] ?>. sıradayız</span> <?= e(money((float) $l['buybox_price'])) ?>
                    <?php else: ?><span class="muted">Kontrol edilmedi</span><?php endif; ?>
                    <?= (float) $l['override_price'] > 0 ? '<div>Otomatik fiyat: <strong>' . e(money((float) $l['override_price'])) . '</strong></div>' : '' ?>
                    <form class="inline-form" method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code . '/listeleme/' . $l['id'])) ?>">
                        <?= csrf_field() ?><input type="hidden" name="durum" value="<?= e($filter) ?>">
                        <label class="check"><input type="checkbox" name="auto_price" value="1" <?= $l['auto_price'] ? 'checked' : '' ?>> Otomatik</label>
                        <input name="min_price" value="<?= (float) $l['min_price'] > 0 ? e((string) $l['min_price']) : '' ?>" placeholder="taban <?= $l['floor'] > 0 ? e(number_format((float) $l['floor'], 2, ',', '.')) : 'maliyet yok' ?>" size="9" inputmode="decimal">
                        <button class="btn btn-sm">Kaydet</button>
                    </form>
                </td>
                <?php endif; ?>
                <td><form method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code . '/cikar/' . $l['id'])) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Bağlantıyı kaldır">×</button></form></td></tr>
        <?php endforeach; ?>
        <?php if (!$listings): ?><tr><td colspan="7" class="muted">Henüz bağlı ürün yok. "Barkodlu ürünleri bağla" ile başlayın.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="card">
        <h2>Son siparişler</h2>
        <?php if (!$orders): ?><p class="muted small">Henüz sipariş alınmadı.</p><?php else: ?>
        <table class="table"><tbody><?php foreach ($orders as $o): ?>
            <tr><td><a href="<?= e(url('/yonetim/siparisler/' . $o['order_id'])) ?>"><?= e((string) $o['number']) ?></a></td><td class="small"><?= e($o['remote_status']) ?></td>
                <td class="right"><?= e(money((float) $o['grand_total'])) ?></td><td class="small muted"><?= e(date('d.m.Y H:i', strtotime((string) $o['created_at']))) ?></td></tr>
        <?php endforeach; ?></tbody></table><?php endif; ?>
    </section>
</div>
<aside>
    <section class="card">
        <h2>Bağlantı</h2>
        <form class="form" method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code)) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <?php foreach ($c->fields() as $f): $v = (string) ($config[$f['key']] ?? ''); ?>
                <?php if ($f['type'] === 'bool'): ?><label class="check"><input type="checkbox" name="f_<?= e($f['key']) ?>" value="1" <?= $v === '1' ? 'checked' : '' ?>> <?= e($f['label']) ?></label>
                <?php elseif ($f['type'] === 'select'): $v = $v !== '' ? $v : (string) ($f['default'] ?? ''); ?><label><?= e($f['label']) ?><select name="f_<?= e($f['key']) ?>"><?php foreach ($f['options'] as $ok => $ol): ?><option value="<?= e((string) $ok) ?>" <?= $v === (string) $ok ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select></label>
                <?php elseif ($f['type'] === 'secret'): ?><label><?= e($f['label']) ?><input type="password" name="f_<?= e($f['key']) ?>" placeholder="<?= $v !== '' ? 'Kayıtlı (değiştirmek için yazın)' : '' ?>" autocomplete="new-password"></label>
                <?php else: ?><label><?= e($f['label']) ?><input name="f_<?= e($f['key']) ?>" value="<?= e($v) ?>"></label><?php endif; ?>
                <?php if (!empty($f['help'])): ?><p class="help small"><?= e($f['help']) ?></p><?php endif; ?>
            <?php endforeach; ?>
            <h3>Fiyat ve stok</h3>
            <div class="grid-2">
                <label>Fiyata eklenecek (%)<input name="markup_percent" value="<?= e((string) $rules['percent']) ?>" inputmode="decimal"></label>
                <label>Sabit ek (TL)<input name="markup_fixed" value="<?= e((string) $rules['fixed']) ?>" inputmode="decimal"></label>
                <label>Yuvarlama<select name="rounding"><?php foreach (['none' => 'Yok', 'int' => 'Tam TL', 'x90' => ',90', 'x99' => ',99'] as $k => $v): ?><option value="<?= $k ?>" <?= $rules['rounding'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
                <label>Stok tamponu (adet)<input name="stock_buffer" value="<?= (int) $rules['buffer'] ?>" inputmode="numeric"></label>
                <label>Komisyon (%, kâr-zarar için)<input name="commission" value="<?= e((string) $rules['commission']) ?>" inputmode="decimal"></label>
            </div>
            <p class="help">Örn. %15 eklerseniz sitede 1.000 TL olan ürün <?= e($c->label()) ?>'da 1.150 TL'den satılır. Stok tamponu, aynı anda iki yerde satılıp stok yetmemesini önlemek için gönderilen stoktan düşülür.</p>
            <label class="check"><input type="checkbox" name="import_orders" value="1" <?= $rules['orders'] ? 'checked' : '' ?>> Siparişleri siteye al ve stoktan düş</label>
            <label class="check"><input type="checkbox" name="active" value="1" <?= $active ? 'checked' : '' ?>> Bağlantı açık</label>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button>
                <button class="btn" formaction="<?= e(url('/yonetim/pazaryeri/' . $code . '/dene')) ?>">Bağlantıyı dene</button></div>
        </form>
    </section>
    <?php if ($bbCapable): ?>
    <section class="card">
        <h2>Buybox</h2>
        <form class="form" method="post" action="<?= e(url('/yonetim/pazaryeri/' . $code . '/buybox')) ?>">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="enabled" value="1" <?= $bb['enabled'] ? 'checked' : '' ?>> Buybox durumunu 30 dakikada bir kontrol et</label>
            <label class="check"><input type="checkbox" name="auto" value="1" <?= $bb['auto'] ? 'checked' : '' ?>> Otomatik fiyatı açık ürünlerde fiyatı ayarla</label>
            <div class="grid-2">
                <label>En düşük kâr (%)<input name="min_margin" value="<?= e((string) $bb['min_margin']) ?>" inputmode="decimal"></label>
                <label>Rakibin altına (TL)<input name="step" value="<?= e((string) $bb['step']) ?>" inputmode="decimal"></label>
            </div>
            <p class="help">Fiyat, alış maliyetine KDV, en düşük kâr ve komisyon eklenerek bulunan tabanın altına hiç inmez; normal fiyatınızın üstüne de çıkmaz.
                Buybox kaybedilince <?= e(setting('mail.admin_to', setting('site.email')) ?: 'yönetici') ?> adresine e-posta gider. Maliyeti girilmemiş ürünlerde yalnızca izleme yapılır.</p>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button><button class="btn" name="run" value="1" <?= $active ? '' : 'disabled' ?>>Şimdi kontrol et</button></div>
        </form>
    </section>
    <?php endif; ?>
    <section class="card">
        <h2>Son işlemler</h2>
        <?php foreach ($logs as $lg): ?>
            <p class="small"><span class="<?= $lg['ok'] ? '' : 'text-danger' ?>"><?= e($lg['message']) ?></span><br><span class="muted"><?= e(date('d.m H:i', strtotime((string) $lg['created_at']))) ?></span></p>
        <?php endforeach; ?>
        <?php if (!$logs): ?><p class="muted small">Henüz işlem yok.</p><?php endif; ?>
    </section>
</aside>
</div>
