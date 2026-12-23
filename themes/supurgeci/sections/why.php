<?php
/** @var array $section */
require_once dirname(__DIR__) . '/icons.php';
$items = [
    ['swap', 'Uymazsa ücretsiz değişim', 'Aldığın parça robotuna uymazsa kullanmadan geri gönder, doğrusunu ek ücret almadan gönderelim.'],
    ['wa', 'Doğru parçayı birlikte bulalım', 'Modelinden emin değilsen robotunun fotoğrafını WhatsApp\'tan gönder, uyumlu parçayı biz söyleyelim.'],
    ['star', 'Süpürgeci puanı', 'Eski robotunu bize sattığında yeni alışverişinde kullanabileceğin puan kazan.'],
];
// Kargo vaadi ayardaki gerçek sınırdan gelir; sabit "düşük sınır" yazısı 3.000 TL gibi yüksek bir sınırla çelişiyordu
$freeLimit = setting_float('store.free_shipping_limit');
$items[] = $freeLimit > 0
    ? ['truck', number_format($freeLimit, 0, ',', '.') . ' TL üzeri ücretsiz kargo', 'Bu tutarın üzerindeki siparişlerde kargo ücretini biz ödüyoruz.']
    : ['truck', 'Kargo takibi', 'Siparişin kargoya verildiğinde takip numarası e-postana gelir.'];
?>
<section class="container section">
    <div class="section-head"><div><h2><?= e($section['title']) ?></h2><p>Robot süpürgende sorun çıktığında yanında olmak için çalışıyoruz</p></div></div>
    <div class="why">
        <?php foreach ($items as [$icon, $t, $d]): ?><div><span class="ti"><?= ic($icon, 26) ?></span><h3><?= e($t) ?></h3><p><?= e($d) ?></p></div><?php endforeach; ?>
    </div>
</section>
