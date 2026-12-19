<?php
/** Sipariş durumu (müşteri, gizli bağlantıyla). @var array $o @var \Sp\Modules\Shop\Payment\Gateway|null $gateway @var bool $isNew @var bool $canRetry @var bool $returnable @var array $returns @var \Sp\Modules\Storefront\Storefront $store */
require_once __DIR__ . '/icons.php';
use Sp\Modules\Shop\Address;
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
$steps = ['pending' => 'Sipariş alındı', 'processing' => 'Hazırlanıyor', 'shipped' => 'Kargoda', 'delivered' => 'Teslim edildi'];
$keys = array_keys($steps);
$cur = array_search($o['status'] === 'completed' ? 'delivered' : $o['status'], $keys, true);
$reasons = ['Robotuma uymadı', 'Yanlış ürün geldi', 'Hasarlı / kusurlu geldi', 'Vazgeçtim', 'Diğer'];
?>
<div class="container shop-page narrow">
    <?php if ($isNew): ?>
        <div class="thanks"><?= ic('check', 28) ?><div><h1>Siparişiniz alındı, teşekkürler</h1><p>Sipariş numaranız <strong><?= e($o['number']) ?></strong>. Bilgileri <?= e($o['email']) ?> adresine de gönderdik.</p></div></div>
    <?php else: ?>
        <h1>Sipariş <?= e($o['number']) ?></h1>
    <?php endif; ?>

    <?php if (($payResult ?? '') === 'hata' && $o['payment_status'] !== 'paid'): ?><div class="problem box">Ödeme tamamlanamadı. Kart bilgilerinizi kontrol edip tekrar deneyebilir ya da başka bir kart kullanabilirsiniz.</div><?php endif; ?>
    <?php if (in_array($o['status'], ['cancelled', 'refunded'], true)): ?>
        <div class="problem box"><?= e($o['status_label']) ?>.</div>
    <?php else: ?>
        <ol class="steps"><?php foreach ($steps as $k => $l): $i = array_search($k, $keys, true); ?><li class="<?= $cur !== false && $i <= $cur ? 'done' : '' ?>"><span><?= $i + 1 ?></span><?= e($l) ?></li><?php endforeach; ?></ol>
    <?php endif; ?>

    <?php if ($canRetry): ?>
        <section class="box notice">
            <?php if (($payResult ?? '') === 'kontrol' && $o['payment_status'] !== 'failed'): ?><p><strong>Ödemeniz bankadan onaylanıyor.</strong> Birkaç saniye içinde bu sayfa yenilenecek; olmazsa sayfayı kendiniz yenileyebilirsiniz.</p><script>setTimeout(() => { if (!/[?&]r=\d/.test(location.search)) location.replace(location.href + '&r=1'); }, 5000);</script><?php endif; ?>
            <p><?= $o['payment_status'] === 'failed' ? 'Ödemeniz tamamlanamadı.' : 'Ödemeniz henüz tamamlanmadı.' ?> Siparişiniz <?= (int) setting('shop.unpaid_cancel_hours', '2') ?> saat boyunca sizin için ayrıldı.</p>
            <a class="btn btn-primary" href="<?= e(url('/siparis/' . $o['track_token'] . '/ode')) ?>"><?= ic('lock', 18) ?> Ödemeyi tamamla</a>
        </section>
    <?php endif; ?>
    <?php if ($o['tracking_number']): ?>
        <section class="box"><h2>Kargo</h2><p><?= e($o['carrier_label']) ?> · Takip no: <strong><?= e($o['tracking_number']) ?></strong>
            <?php if ($o['tracking_url']): ?> · <a href="<?= e($o['tracking_url']) ?>" target="_blank" rel="noopener" style="color:var(--action);font-weight:600">Kargonu takip et</a><?php endif; ?></p></section>
    <?php endif; ?>

    <?php foreach ((array) app()->events()->filter('shop.order_page.boxes', [], ['order' => $o]) as $box): ?><?= $box ?><?php endforeach; ?>

    <section class="box">
        <h2>Ürünler</h2>
        <ul class="mini-items">
            <?php foreach ($o['items'] as $i): ?><li><span><?php if ($i['image']): ?><img src="<?= e($store->img($i['image'], 'thumb')) ?>" alt="" width="44" height="44"><?php endif; ?><?= e($i['name']) ?><?= $i['variant_label'] ? ' · ' . e($i['variant_label']) : '' ?><?php foreach ((array) json_decode((string) ($i['custom'] ?? ''), true) as $cf): ?> · <?= e((string) ($cf['label'] ?? '')) ?>: <?= e((string) ($cf['value'] ?? '')) ?><?php endforeach; ?> × <?= (int) $i['qty'] ?></span><b><?= e(money((float) $i['line_total'])) ?></b></li><?php endforeach; ?>
        </ul>
        <dl class="totals">
            <div><dt>Ürünler</dt><dd><?= e(money((float) $o['subtotal'])) ?></dd></div>
            <?php if ((float) $o['discount_total'] > 0): ?><div class="disc"><dt>İndirim</dt><dd>−<?= e(money((float) $o['discount_total'])) ?></dd></div><?php endif; ?>
            <?php if ((int) $o['points_used'] > 0): ?><div class="disc"><dt>Süpürgeci puanı</dt><dd>−<?= e(money((float) $o['points_used'])) ?></dd></div><?php endif; ?>
            <div><dt>Kargo</dt><dd><?= (float) $o['shipping_total'] > 0 ? e(money((float) $o['shipping_total'])) : 'Ücretsiz' ?></dd></div>
            <?php if ((float) $o['fee_total'] != 0): ?><div><dt><?= (float) $o['fee_total'] > 0 ? 'Ödeme ek ücreti' : 'Ödeme indirimi' ?></dt><dd><?= e(money((float) $o['fee_total'])) ?></dd></div><?php endif; ?>
            <div class="grand"><dt>Toplam</dt><dd><?= e(money((float) $o['grand_total'])) ?></dd></div>
        </dl>
        <p class="muted small">Ödeme: <?= e($o['payment_method_label']) ?> · <?= e($o['payment_label']) ?> · Teslimat: <?= e($o['shipping']['full_name'] ?? '') ?>, <?= e(Address::oneLine($o['shipping'])) ?></p>
    </section>

    <?php if ($returns): ?>
        <section class="box"><h2>İade ve değişim talepleriniz</h2>
            <ul><?php foreach ($returns as $rr): ?><li><?= $rr['type'] === 'exchange' ? 'Değişim' : 'İade' ?> · <?= e($rr['reason']) ?> · <strong><?= e(\Sp\Modules\Shop\Admin\ReturnsController::STATUSES[$rr['status']] ?? $rr['status']) ?></strong><?= $rr['admin_note'] !== '' ? ' · ' . e($rr['admin_note']) : '' ?></li><?php endforeach; ?></ul>
        </section>
    <?php endif; ?>
    <?php if ($returnable): ?>
        <details class="box">
            <summary><strong>Ürün robotuna uymadı mı? Değişim veya iade iste</strong></summary>
            <form method="post" action="<?= e(url('/siparis/' . $o['track_token'] . '/iade')) ?>" class="form-stack">
                <?= csrf_field() ?>
                <?php foreach ($o['items'] as $i): ?><label class="ret-item"><span><?= e($i['name']) ?></span><select name="items[<?= (int) $i['id'] ?>]"><?php for ($q = 0; $q <= (int) $i['qty']; $q++): ?><option value="<?= $q ?>"><?= $q ?> adet</option><?php endfor; ?></select></label><?php endforeach; ?>
                <label>Ne istiyorsunuz?<select name="type"><option value="exchange">Uyan ürünle değişim (ücretsiz)</option><option value="return">Ücret iadesi</option></select></label>
                <label>Sebep<select name="reason"><?php foreach ($reasons as $rs): ?><option><?= e($rs) ?></option><?php endforeach; ?></select></label>
                <label>Açıklama (robotunuzun modeli işimizi kolaylaştırır)<textarea name="note" rows="2"></textarea></label>
                <button class="btn btn-primary">Talebi gönder</button>
            </form>
        </details>
    <?php endif; ?>
    <p class="muted small">Sorunuz mu var? <?php if ($wa = $store->whatsappLink('Merhaba, ' . $o['number'] . ' numaralı siparişim hakkında yazıyorum.')): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" style="color:var(--action)">WhatsApp'tan yazın</a><?php else: ?>Bize e-postayla yazın<?php endif; ?>, sipariş numaranızı belirtin.</p>
</div>
