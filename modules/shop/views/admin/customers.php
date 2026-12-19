<?php /** @var array $rows @var int $page @var int $pages @var string $q */ ?>
<form class="filters" method="get"><input name="q" value="<?= e($q) ?>" placeholder="Ad, e-posta veya telefon"><button class="btn">Ara</button></form>
<section class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>Müşteri</th><th>Telefon</th><th class="right">Sipariş</th><th class="right">Harcama</th><th class="right">Puan</th><th>Kayıt</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
        <tr><td><a href="<?= e(url('/yonetim/musteriler/' . $c['id'])) ?>"><?= e($c['first_name'] . ' ' . $c['last_name']) ?></a><br><span class="muted small"><?= e($c['email']) ?></span><?= $c['active'] ? '' : ' <span class="badge">Kapalı</span>' ?></td>
            <td><?= e($c['phone']) ?></td><td class="right"><?= (int) $c['order_count'] ?></td><td class="right"><?= e(money((float) $c['spent'])) ?></td><td class="right"><?= (int) $c['points'] ?></td>
            <td class="small"><?= e(date('d.m.Y', strtotime((string) $c['created_at']))) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">Müşteri yok.</td></tr><?php endif; ?>
    </tbody>
</table></div></section>
<?= $this->insert('system::pagination', ['page' => $page, 'pages' => $pages]) ?>
