<?php /** @var array $r @var array $policy */ ?>
<p>Merhaba <?= e($r['name']) ?>,</p>
<p>Robotunu sat talebinizi aldık. İnceleyip size en kısa sürede dönüş yapacağız.</p>
<?= $this->render('buyback::mail/_summary', ['r' => $r, 'policy' => $policy]) ?>
<?php if ((float) $r['offer_max'] > 0): ?>
    <p>Tahmini teklif aralığı: <strong><?= e(money((float) $r['offer_min'])) ?> - <?= e(money((float) $r['offer_max'])) ?></strong></p>
<?php else: ?>
    <p>Bu model için tahmini fiyatı ekibimiz belirleyip size iletecek.</p>
<?php endif; ?>
<p style="color:#5d6e86;font-size:13px">Bu fiyat tahminidir ve bağlayıcı değildir. Net teklif, robotunuz bize ulaşıp incelendikten sonra verilir. Net teklifi kabul etmezseniz robotunuz size geri gönderilir.</p>
<p><a href="<?= e(url('/robotunu-sat/talep/' . $r['token'])) ?>" style="color:#0877b8">Talebinizin durumunu görün</a></p>
