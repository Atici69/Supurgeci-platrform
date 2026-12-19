<?php /** @var array $rows @var array|null $edit @var array|null $product */
$d = $edit ?? ['id' => 0, 'product_id' => $product['id'] ?? 0, 'name' => $product['name'] ?? '', 'sku' => $product['sku'] ?? '', 'deal_price' => '', 'starts_at' => date('Y-m-d H:00:00', time() + 3600),
    'ends_at' => date('Y-m-d H:00:00', time() + 7200), 'stock_limit' => 0, 'title' => '', 'status' => 'scheduled'];
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : '';
$st = ['running' => ['Yayında', 'ok'], 'scheduled' => ['Planlandı', ''], 'ended' => ['Bitti', 'muted'], 'cancelled' => ['İptal', 'muted']]; ?>
<div class="layout-2">
<section class="card">
    <h2>Saatlik fırsatlar</h2>
    <p class="muted small">Fırsat başlayınca ürünün fiyatı fırsat fiyatına iner, eski fiyat üstü çizili görünür ve ana sayfadaki fırsat bölümünde geri sayımla gösterilir.
        Süre dolunca ya da fırsat stoğu bitince eski fiyat kendiliğinden geri gelir. Pazaryerlerine fırsat fiyatı gönderilmez.</p>
    <table class="table"><thead><tr><th>Ürün</th><th class="right">Fiyat</th><th>Zaman</th><th class="right">Satılan</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $x): [$label, $tone] = $st[$x['status']] ?? [$x['status'], '']; ?>
        <tr><td><?php if (in_array($x['status'], ['scheduled', 'running'], true)): ?><a href="?id=<?= (int) $x['id'] ?>"><strong><?= e($x['name']) ?></strong></a><?php else: ?><strong><?= e($x['name']) ?></strong><?php endif; ?>
                <div class="muted small"><?= e($x['sku']) ?><?= $x['title'] !== '' ? ' · ' . e($x['title']) : '' ?></div></td>
            <td class="right"><b><?= e(money((float) $x['deal_price'])) ?></b><?php if ((float) $x['original_price'] > 0): ?><div class="muted small"><s><?= e(money((float) $x['original_price'])) ?></s></div><?php endif; ?></td>
            <td class="small"><?= e(date('d.m H:i', strtotime((string) $x['starts_at']))) ?> – <?= e(date('d.m H:i', strtotime((string) $x['ends_at']))) ?><div><span class="badge <?= $tone ?>"><?= e($label) ?></span> <?= $x['end_reason'] !== '' ? '<span class="muted">' . e($x['end_reason']) . '</span>' : '' ?></div></td>
            <td class="right"><?= (int) $x['sold'] ?><?= (int) $x['stock_limit'] ? ' / ' . (int) $x['stock_limit'] : '' ?></td>
            <td class="right"><?php if (in_array($x['status'], ['scheduled', 'running'], true)): ?><form method="post" action="<?= e(url('/yonetim/firsatlar/' . $x['id'] . '/iptal')) ?>" onsubmit="return confirm('Fırsat iptal edilsin mi?')"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">İptal</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Henüz fırsat yok.</td></tr><?php endif; ?>
    </tbody></table>
</section>
<aside>
<section class="card">
    <h2><?= $d['id'] ? 'Fırsatı düzenle' : 'Fırsat ekle' ?></h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/firsatlar')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
        <?php if ($d['product_id']): ?>
            <input type="hidden" name="product_id" value="<?= (int) $d['product_id'] ?>">
            <p><strong><?= e($d['name']) ?></strong><br><span class="muted small"><?= e($d['sku']) ?><?= isset($product['price']) ? ' · şu anki fiyat ' . e(money((float) $product['price'])) : '' ?></span></p>
        <?php else: ?>
            <label>Ürün stok kodu veya barkodu<input name="product" required placeholder="ör. SPG-1042"></label>
            <p class="muted small">Ürün listesinde ürünün yanındaki "Fırsat yap" bağlantısıyla da buraya gelebilirsiniz.</p>
        <?php endif; ?>
        <label>Fırsat fiyatı (TL, KDV dahil)<input name="deal_price" value="<?= e((string) $d['deal_price']) ?>" inputmode="decimal" required></label>
        <div class="grid-2">
            <label>Başlangıç<input type="datetime-local" name="starts_at" value="<?= e($dt($d['starts_at'])) ?>" required></label>
            <label>Bitiş<input type="datetime-local" name="ends_at" value="<?= e($dt($d['ends_at'])) ?>" required></label>
        </div>
        <label>Fırsat stoğu (0: ürün stoğu kadar)<input name="stock_limit" value="<?= (int) $d['stock_limit'] ?>" inputmode="numeric"></label>
        <label>Başlık (isteğe bağlı)<input name="title" value="<?= e((string) $d['title']) ?>" maxlength="120" placeholder="ör. Akşam fırsatı"></label>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($d['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
    </form>
    <p class="muted small">Ana sayfada görünmesi için Vitrin › Ana sayfa ekranında "Saatlik fırsat ürünü" bölümünü ekleyin.</p>
</section>
</aside>
</div>
