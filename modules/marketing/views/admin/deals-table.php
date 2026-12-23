<?php /** Saatlik fırsat listesi (panelde 30 sn'de bir kendiliğinden yenilenir). @var array $rows */
$st = ['running' => ['Yayında', 'ok'], 'scheduled' => ['Planlandı', ''], 'ended' => ['Bitti', 'muted'], 'cancelled' => ['İptal', 'muted']]; ?>
<table class="table"><thead><tr><th>Ürün</th><th class="right">Fiyat</th><th>Zaman</th><th class="right">Satılan</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $x): [$label, $tone] = $st[$x['status']] ?? [$x['status'], '']; $live = in_array($x['status'], ['scheduled', 'running'], true); $auto = ($x['source'] ?? '') === 'auto'; ?>
    <tr><td><?php if ($live): ?><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['name']) ?></strong></a><?php else: ?><strong><?= e($x['name']) ?></strong><?php endif; ?>
            <div class="muted small"><?= e($x['sku']) ?><?= $x['title'] !== '' ? ' · ' . e($x['title']) : '' ?><?= $auto ? ' · <span class="badge">Otomatik sıra</span>' : '' ?></div></td>
        <td class="right"><b><?= e(money((float) $x['deal_price'])) ?></b><?php if ((float) $x['original_price'] > 0): ?><div class="muted small"><s><?= e(money((float) $x['original_price'])) ?></s></div><?php endif; ?></td>
        <td class="small"><?= e(date('d.m H:i', strtotime((string) $x['starts_at']))) ?> – <?= e(date('d.m H:i', strtotime((string) $x['ends_at']))) ?>
            <div><span class="badge <?= $tone ?>"><?= e($label) ?></span>
            <?php if ($x['status'] === 'running'): ?> <span class="muted">bitime <b class="deal-left-time" data-end="<?= e(date('c', strtotime((string) $x['ends_at']))) ?>">--:--:--</b></span><?php endif; ?>
            <?= $x['end_reason'] !== '' ? '<span class="muted">' . e($x['end_reason']) . '</span>' : '' ?></div></td>
        <td class="right"><?= (int) $x['sold'] ?><?= (int) $x['stock_limit'] ? ' / ' . (int) $x['stock_limit'] : '' ?></td>
        <td class="right"><?php if ($live): ?><form method="post" action="<?= e(url('/yonetim/firsatlar/' . $x['id'] . '/iptal')) ?>" onsubmit="return confirm('Fırsat iptal edilsin mi?')"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">İptal</button></form>
            <?php else: ?><form method="post" action="<?= e(url('/yonetim/firsatlar/' . $x['id'] . '/tekrar')) ?>" title="Aynı süre, aynı indirim oranı ve aynı fırsat stoğuyla şimdi başlar"><?= csrf_field() ?><button class="btn btn-sm">Tekrar başlat</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="muted">Henüz fırsat yok.</td></tr><?php endif; ?>
</tbody></table>
