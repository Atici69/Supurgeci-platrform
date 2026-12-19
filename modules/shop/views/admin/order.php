<?php /** @var array $o @var array $returns @var array $carriers @var array|null $customer */
use Sp\Modules\Shop\Orders;
use Sp\Modules\Shop\Address;
$a = $o['shipping']; $b = $o['billing'];
?>
<div class="toolbar">
    <a class="btn" href="<?= e(url('/yonetim/siparisler')) ?>">← Siparişler</a>
    <a class="btn btn-ghost" href="<?= e(url('/siparis/' . $o['track_token'])) ?>" target="_blank" rel="noopener">Müşterinin gördüğü sayfa ↗</a>
    <form method="post" action="<?= e(url('/yonetim/siparisler/' . $o['id'] . '/eposta')) ?>"><?= csrf_field() ?><button class="btn btn-ghost" data-confirm="Sipariş e-postası müşteriye tekrar gönderilsin mi?">Sipariş e-postasını tekrar gönder</button></form>
    <span class="muted small"><?= e(date('d.m.Y H:i', strtotime((string) $o['created_at']))) ?> · <?= e($o['ip']) ?></span>
</div>
<div class="layout-2">
    <div>
        <section class="card">
            <div class="card-head"><h2>Ürünler</h2><span class="badge"><?= e($o['status_label']) ?></span></div>
            <table class="table"><thead><tr><th>Ürün</th><th>Stok kodu</th><th class="right">Birim</th><th class="right">Adet</th><th class="right">Tutar</th></tr></thead><tbody>
            <?php foreach ($o['items'] as $i): ?>
                <tr><td><?php if ($i['product_id']): ?><a href="<?= e(url('/yonetim/urunler/' . $i['product_id'])) ?>"><?= e($i['name']) ?></a><?php else: ?><?= e($i['name']) ?><?php endif; ?>
                    <?php if ($i['variant_label']): ?><br><span class="muted small"><?= e($i['variant_label']) ?></span><?php endif; ?>
                    <?php foreach ((array) json_decode((string) ($i['custom'] ?? ''), true) as $ci => $cf): ?><br><span class="small"><b><?= e((string) ($cf['label'] ?? '')) ?>:</b> <?php if (!empty($cf['file'])): ?><a href="<?= e(url('/yonetim/siparis-dosyasi/' . $i['id'] . '/' . $ci)) ?>"><?= e((string) $cf['value']) ?></a><?php else: ?><?= e((string) ($cf['value'] ?? '')) ?><?php endif; ?></span><?php endforeach; ?></td>
                    <td><code><?= e($i['sku']) ?></code></td><td class="right"><?= e(money((float) $i['unit_price'])) ?></td><td class="right"><?= (int) $i['qty'] ?></td><td class="right"><?= e(money((float) $i['line_total'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody><tfoot>
                <tr><td colspan="4" class="right">Ara toplam</td><td class="right"><?= e(money((float) $o['subtotal'])) ?></td></tr>
                <?php if ((float) $o['discount_total'] > 0): ?><tr><td colspan="4" class="right">İndirim<?= $o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '' ?></td><td class="right">−<?= e(money((float) $o['discount_total'])) ?></td></tr><?php endif; ?>
                <?php if ((int) $o['points_used'] > 0): ?><tr><td colspan="4" class="right">Süpürgeci puanı</td><td class="right">−<?= e(money((float) $o['points_used'])) ?></td></tr><?php endif; ?>
                <tr><td colspan="4" class="right">Kargo</td><td class="right"><?= (float) $o['shipping_total'] > 0 ? e(money((float) $o['shipping_total'])) : 'Ücretsiz' ?></td></tr>
                <?php if ((float) $o['fee_total'] != 0): ?><tr><td colspan="4" class="right"><?= (float) $o['fee_total'] > 0 ? 'Ödeme ek ücreti' : 'Ödeme indirimi' ?></td><td class="right"><?= e(money((float) $o['fee_total'])) ?></td></tr><?php endif; ?>
                <tr><td colspan="4" class="right"><strong>Toplam (KDV dahil)</strong></td><td class="right"><strong><?= e(money((float) $o['grand_total'])) ?></strong></td></tr>
            </tfoot></table>
            <?php if ($o['customer_note'] !== ''): ?><p class="alert alert-warning"><strong>Müşteri notu:</strong> <?= e($o['customer_note']) ?></p><?php endif; ?>
        </section>
        <section class="card">
            <h2>Sipariş geçmişi</h2>
            <table class="table"><tbody>
            <?php foreach (array_reverse($o['history']) as $h): ?>
                <tr><td class="small muted" style="white-space:nowrap"><?= e(date('d.m.Y H:i', strtotime((string) $h['created_at']))) ?></td><td><strong><?= e(Orders::STATUSES[$h['status']] ?? $h['status']) ?></strong> · <?= e($h['note']) ?>
                    <?= $h['notified'] ? '<span class="badge">müşteriye bildirildi</span>' : '' ?> <span class="muted small"><?= e($h['user_name'] ?? '') ?></span></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </section>
        <?php if ($returns): ?>
            <section class="card"><h2>İade / değişim talepleri</h2>
                <table class="table"><tbody><?php foreach ($returns as $rr): ?><tr><td><?= $rr['type'] === 'exchange' ? 'Değişim' : 'İade' ?> · <?= e($rr['name'] ?? '') ?> × <?= (int) $rr['qty'] ?></td><td><?= e($rr['reason']) ?></td><td><a href="<?= e(url('/yonetim/iadeler')) ?>"><?= e($rr['status']) ?></a></td></tr><?php endforeach; ?></tbody></table>
            </section>
        <?php endif; ?>
    </div>
    <aside>
        <section class="card">
            <h2>Durum ve kargo</h2>
            <form class="form" method="post" action="<?= e(url('/yonetim/siparisler/' . $o['id'])) ?>">
                <?= csrf_field() ?>
                <label>Durum<select name="status"><?php foreach (Orders::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                <label>Kargo firması<?php if ($carriers): ?><select name="carrier"><option value="">— Seçin —</option><?php foreach ($carriers as $k => $l): ?><option value="<?= e($k) ?>" <?= $o['carrier'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?php else: ?><input name="carrier" value="<?= e($o['carrier']) ?>"><?php endif; ?></label>
                <label>Kargo takip numarası<input name="tracking_number" value="<?= e($o['tracking_number']) ?>"></label>
                <label>Müşteriye görünecek not (isteğe bağlı)<textarea name="note" rows="2"></textarea></label>
                <label class="check"><input type="checkbox" name="notify" value="1" checked> Durum değişirse müşteriye e-posta gönder</label>
                <label>İç not (müşteri görmez)<textarea name="admin_note" rows="2"><?= e($o['admin_note']) ?></textarea></label>
                <p class="help">İptal veya iade seçilirse ürünler stoğa geri eklenir. Teslim edildi seçilince müşteriye Süpürgeci puanı yüklenir.</p>
                <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
            </form>
        </section>
        <section class="card">
            <h2>Ödeme</h2>
            <p><strong><?= e($o['payment_method_label']) ?></strong> · <?= e($o['payment_label']) ?><?= (int) $o['installments'] > 1 ? ' · ' . (int) $o['installments'] . ' taksit' : '' ?></p>
            <?php if ($o['payment_ref']): ?><p class="small muted">İşlem no: <?= e($o['payment_ref']) ?></p><?php endif; ?>
            <?php if ($o['payment_status'] !== 'paid' && !in_array($o['status'], ['cancelled', 'refunded'], true)): ?>
                <form class="form" method="post" action="<?= e(url('/yonetim/siparisler/' . $o['id'] . '/odendi')) ?>"><?= csrf_field() ?>
                    <label>Dekont / açıklama (isteğe bağlı)<input name="ref"></label>
                    <button class="btn" data-confirm="Ödemenin hesaba geçtiğini kontrol ettiniz mi?">Ödeme alındı olarak işaretle</button></form>
            <?php endif; ?>
        </section>
        <section class="card">
            <h2>Müşteri</h2>
            <p><strong><?= e($o['customer_name']) ?></strong><br><?= e($o['email']) ?><br><?= e($o['phone']) ?></p>
            <?php if ($customer): ?><p><a href="<?= e(url('/yonetim/musteriler/' . $customer['id'])) ?>">Müşteri kartı →</a></p><?php else: ?><p class="muted small">Misafir alışverişi</p><?php endif; ?>
            <h3>Teslimat adresi</h3>
            <p><?= e($a['full_name'] ?? '') ?><br><?= e(Address::oneLine($a)) ?><br><?= e($a['phone'] ?? '') ?></p>
            <h3>Fatura</h3>
            <p><?php if (($b['invoice_type'] ?? '') === 'corporate'): ?><?= e($b['company']) ?><br><?= e($b['tax_office']) ?> · <?= e($b['tax_number']) ?><br><?php else: ?><?= e($b['full_name'] ?? '') ?><br><?php endif; ?><?= e(Address::oneLine($b)) ?></p>
        </section>
        <?php foreach ((array) app()->events()->filter('shop.admin.order_panels', [], ['order' => $o]) as $panel): ?><?= $panel ?><?php endforeach; ?>
    </aside>
</div>
