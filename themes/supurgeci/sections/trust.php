<?php
/** @var \Sp\Modules\Storefront\Storefront $store */
require_once dirname(__DIR__) . '/icons.php';
$free = $store->freeShippingLimit();
$items = [
    ['truck', $free > 0 ? number_format($free, 0, ',', '.') . ' TL üzeri ücretsiz kargo' : 'Hızlı kargo', setting('store.dispatch_text', 'Siparişin hızla yola çıkar')],
    ['swap', 'Uymazsa ücretsiz değişim', 'Parça robotuna uymazsa değiştiriyoruz'],
    ['shield', 'Orijinal ve garantili', 'Faturalı, garanti belgeli ürünler'],
    ['lock', 'Güvenli ödeme', '3D Secure ile korunan kart ödemesi'],
    ['wa', 'WhatsApp destek', 'Modelini yaz, doğru parçayı bulalım'],
];
?>
<div class="container section">
    <div class="trust">
        <?php foreach ($items as [$icon, $t, $s]): ?>
            <div><span class="ti"><?= ic($icon) ?></span><span><strong><?= e($t) ?></strong><span><?= e($s) ?></span></span></div>
        <?php endforeach; ?>
    </div>
</div>
