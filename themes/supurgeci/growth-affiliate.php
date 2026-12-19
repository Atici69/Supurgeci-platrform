<?php /** Satış ortağının kendi rapor sayfası. @var array $a @var array $stats @var array $orders @var string $link */
use Sp\Modules\Growth\Affiliates;
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <h1>Merhaba <?= e($a['name']) ?></h1>
    <section class="box">
        <p>Paylaşım bağlantınız: <code><?= e($link) ?></code></p>
        <p class="muted small">Sitenin herhangi bir adresinin sonuna <b>?ref=<?= e($a['code']) ?></b> ekleyerek de paylaşabilirsiniz. Bağlantıdan gelen ziyaretçinin <?= (int) $a['cookie_days'] ?> gün içindeki siparişleri size yazılır.
            Komisyon oranınız %<?= e((string) (float) $a['commission_percent']) ?>; sipariş teslim edilince onaylanır.</p>
    </section>
    <div class="grid cols-4 aff-stats">
        <div class="box"><span class="muted small">Tıklama</span><b><?= (int) $a['clicks'] ?></b></div>
        <div class="box"><span class="muted small">Sipariş</span><b><?= (int) $stats['orders'] ?></b></div>
        <div class="box"><span class="muted small">Onaylı komisyon</span><b><?= e(money($stats['approved'])) ?></b></div>
        <div class="box"><span class="muted small">Ödenen</span><b><?= e(money($stats['paid'])) ?></b></div>
    </div>
    <section class="box">
        <h2>Siparişler</h2>
        <?php if ($orders): ?>
            <div class="table-wrap"><table class="table-plain"><thead><tr><th>Tarih</th><th>Sipariş</th><th>Tutar</th><th>Komisyon</th><th>Durum</th></tr></thead><tbody>
            <?php foreach ($orders as $o): ?><tr><td><?= e(date('d.m.Y', strtotime((string) $o['created_at']))) ?></td><td><?= e(substr((string) $o['number'], 0, 3)) ?>***</td><td><?= e(money((float) $o['base_amount'])) ?></td><td><?= e(money((float) $o['commission'])) ?></td><td><?= e(Affiliates::STATUSES[$o['status']] ?? $o['status']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?><p class="muted">Henüz sipariş yok.</p><?php endif; ?>
    </section>
</div>
