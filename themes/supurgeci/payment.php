<?php /** Kartlı ödeme: sağlayıcının güvenli ödeme formu. @var array $o @var \Sp\Modules\Shop\Payment\Gateway $gateway @var string $embed */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
?>
<div class="container shop-page narrow">
    <h1>Kartla ödeme</h1>
    <p class="muted">Sipariş <strong><?= e($o['number']) ?></strong> · Ödenecek tutar <strong><?= e(money((float) $o['grand_total'])) ?></strong>. Kart bilgileriniz <?= e($gateway->label()) ?> güvenli ödeme sayfasında girilir, bizde saklanmaz.</p>
    <div class="pay-embed"><?= $embed /* yalnızca ödeme sağlayıcısının döndürdüğü form/iframe */ ?></div>
    <p class="muted small" style="margin-top:12px"><a href="<?= e(url('/siparis/' . $o['track_token'])) ?>">Sipariş sayfasına dön</a></p>
</div>
