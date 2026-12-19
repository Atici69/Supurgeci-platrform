<?php /** @var array $r @var array $policy */
use Sp\Modules\Buyback\Buyback; ?>
<p>Merhaba <?= e($r['name']) ?>,</p>
<p>Robotunu sat talebinizin durumu: <strong><?= e(Buyback::STATUSES[$r['status']] ?? $r['status']) ?></strong></p>
<?= $this->render('buyback::mail/_summary', ['r' => $r, 'policy' => $policy]) ?>
<?php if ($r['status'] === 'inspected' && (float) $r['final_price'] > 0): ?>
    <p>İnceleme sonrası net teklifimiz: <strong><?= e(money((float) $r['final_price'])) ?></strong></p>
    <p>Kabul ediyor musunuz? Talep sayfanızdan cevap verebilirsiniz. Kabul etmezseniz robotunuzu size geri göndeririz.</p>
<?php elseif ((float) $r['offer_max'] > 0 && in_array($r['status'], ['offered', 'accepted'], true)): ?>
    <p>Tahmini teklif aralığı: <strong><?= e(money((float) $r['offer_min'])) ?> - <?= e(money((float) $r['offer_max'])) ?></strong></p>
    <p style="color:#5d6e86;font-size:13px">Bu fiyat tahminidir ve bağlayıcı değildir. Net teklif, robotunuz bize ulaşıp incelendikten sonra verilir.</p>
<?php elseif ($r['status'] === 'paid'): ?>
    <p>Ödemeniz yapıldı. Bizi tercih ettiğiniz için teşekkür ederiz.</p>
<?php endif; ?>
<p><a href="<?= e(url('/robotunu-sat/talep/' . $r['token'])) ?>" style="color:#0877b8">Talebinizi görün</a></p>
