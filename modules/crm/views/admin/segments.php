<?php /** @var array $counts @var string $code @var array $members */ use Sp\Modules\Crm\Segments; ?>
<section class="card">
    <h2>Müşteri segmentleri</h2>
    <p class="muted small">Üye müşteriler son sipariş zamanı, sipariş sayısı ve harcamaya göre kendiliğinden gruplanır. Bir segmente toplu e-posta ya da SMS göndermek için <a href="<?= e(url('/yonetim/toplu-ileti')) ?>">Toplu e-posta ve SMS</a> ekranını kullanın.</p>
    <div class="stats">
        <?php foreach (Segments::LIST as $k => [$label, $desc]): ?>
            <a class="stat <?= $code === $k ? 'is-on' : '' ?>" href="?s=<?= e($k) ?>" title="<?= e($desc) ?>"><span class="muted small"><?= e($label) ?></span><b><?= (int) $counts[$k] ?></b></a>
        <?php endforeach; ?>
    </div>
</section>
<section class="card">
    <div class="card-head"><h2><?= e(Segments::LIST[$code][0]) ?></h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/yonetim/musteri-segmentleri/' . $code . '/disa-aktar')) ?>">CSV indir</a></div>
    <p class="muted small"><?= e(Segments::LIST[$code][1]) ?></p>
    <table class="table"><thead><tr><th>Müşteri</th><th class="right">Sipariş</th><th class="right">Harcama</th><th>Son sipariş</th><th class="right">Puan</th></tr></thead><tbody>
    <?php foreach ($members as $m): ?>
        <tr><td><a href="<?= e(url('/yonetim/musteriler/' . $m['id'])) ?>"><strong><?= e(trim($m['first_name'] . ' ' . $m['last_name'])) ?></strong></a><div class="muted small"><?= e($m['email']) ?></div></td>
            <td class="right"><?= (int) $m['orders'] ?></td><td class="right"><?= e(money((float) $m['spend'])) ?></td>
            <td class="small"><?= $m['last_order'] ? e(date('d.m.Y', strtotime((string) $m['last_order']))) : '—' ?></td><td class="right"><?= (int) $m['points'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$members): ?><tr><td colspan="5" class="muted">Bu segmentte müşteri yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
