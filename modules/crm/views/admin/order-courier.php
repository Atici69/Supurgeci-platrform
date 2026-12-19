<?php /** @var array $o @var array $couriers */ use Sp\Modules\Crm\Crm; ?>
<section class="card">
    <h2>Kurye ile teslimat</h2>
    <?php if (!empty($o['courier_status'])): ?><p class="small">Durum: <b><?= e(Crm::COURIER_STATUSES[$o['courier_status']] ?? $o['courier_status']) ?></b></p><?php endif; ?>
    <?php if ($couriers): ?>
        <form class="form" method="post" action="<?= e(url('/yonetim/siparisler/' . $o['id'] . '/kurye')) ?>">
            <?= csrf_field() ?>
            <label>Kurye<select name="courier_id"><option value="0">Kurye yok</option><?php foreach ($couriers as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) ($o['courier_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
            <button class="btn btn-light btn-sm">Kaydet</button>
        </form>
        <p class="muted small">Kurye "Yola çıktım" ve "Teslim ettim" dedikçe sipariş durumu değişir, müşteriye e-posta gider.</p>
    <?php else: ?><p class="muted small"><a href="<?= e(url('/yonetim/kuryeler')) ?>">Kurye ekleyin</a>, sonra siparişleri buradan atayın.</p><?php endif; ?>
</section>
