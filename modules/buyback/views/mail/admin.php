<?php /** @var array $r @var array $policy */
use Sp\Modules\Buyback\Buyback; ?>
<p>Robot alım talebi <strong>#<?= (int) $r['id'] ?></strong> · <?= e(Buyback::STATUSES[$r['status']] ?? $r['status']) ?></p>
<?= $this->render('buyback::mail/_summary', ['r' => $r, 'policy' => $policy]) ?>
<p><?= e($r['name']) ?> · <?= e($r['phone']) ?> · <?= e($r['city']) ?></p>
<?php if ((float) $r['offer_max'] > 0): ?><p>Tahmini aralık: <?= e(money((float) $r['offer_min'])) ?> - <?= e(money((float) $r['offer_max'])) ?></p><?php endif; ?>
<p><a href="<?= e(url('/yonetim/robotunu-sat/talep/' . $r['id'])) ?>" style="color:#0877b8">Panelde aç</a></p>
