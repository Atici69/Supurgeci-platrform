<?php /** @var array $customer @var array $orders @var array $points */
use Sp\Modules\Shop\Orders;
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
?>
<div class="container shop-page">
    <div class="acc-head"><h1>Merhaba <?= e($customer['first_name']) ?></h1>
        <?php if (setting('shop.points_enabled', '1') === '1'): ?><div class="points"><strong><?= (int) $customer['points'] ?></strong> Süpürgeci puanı <span class="muted small">(<?= e(money((float) $customer['points'])) ?> değerinde)</span></div><?php endif; ?></div>
    <?= $this->insert('account/_nav', ['active' => '/hesabim']) ?>
    <?= implode('', (array) app()->events()->filter('storefront.account_dashboard', [], ['customer' => $customer])) ?>
    <section class="box">
        <h2>Siparişlerim</h2>
        <?php if ($orders): ?>
            <div class="table-wrap"><table class="table-plain"><thead><tr><th>Sipariş</th><th>Tarih</th><th>Durum</th><th>Tutar</th></tr></thead><tbody>
            <?php foreach ($orders as $o): ?><tr><td><a href="<?= e(url('/siparis/' . $o['track_token'])) ?>"><strong><?= e($o['number']) ?></strong></a></td><td><?= e(date('d.m.Y', strtotime((string) $o['created_at']))) ?></td><td><?= e(Orders::STATUSES[$o['status']] ?? $o['status']) ?></td><td><?= e(money((float) $o['grand_total'])) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?><p class="muted">Henüz siparişiniz yok. <a href="<?= e(url('/yedek-parca')) ?>">Robotunuza uygun parçayı bulun</a></p><?php endif; ?>
    </section>
    <?php if ($points): ?>
        <section class="box"><h2>Puan hareketleri</h2>
            <table class="table-plain"><tbody><?php foreach ($points as $p): ?><tr><td><?= e(date('d.m.Y', strtotime((string) $p['created_at']))) ?></td><td><?= e($p['note']) ?></td><td><?= (int) $p['delta'] > 0 ? '+' : '' ?><?= (int) $p['delta'] ?></td></tr><?php endforeach; ?></tbody></table>
        </section>
    <?php endif; ?>
</div>
