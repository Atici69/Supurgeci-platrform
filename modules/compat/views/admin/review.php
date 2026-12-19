<?php /** @var array $rows */ ?>
<p class="help">Bu eşleşmeler ürün adında marka ve model geçtiği için kendiliğinden yapıldı ve vitrinde görünüyor. Yanlış olanları seçip kaldırın; kaldırılanlar tekrar eklenmez.</p>
<form method="post" action="<?= e(url('/yonetim/parca-bulucu/otomatik')) ?>">
    <?= csrf_field() ?>
    <div class="toolbar">
        <button class="btn btn-danger" name="action" value="reject">Seçilenleri kaldır</button>
        <button class="btn" name="action" value="approve">Seçilenleri onayla</button>
        <button class="btn btn-primary" name="action" value="approve_all" data-confirm="Listedeki bütün otomatik eşleşmeler onaylansın mı?">Hepsini onayla</button>
        <a class="btn btn-ghost" href="<?= e(url('/yonetim/parca-bulucu')) ?>">← Parça bulucu</a>
    </div>
    <section class="card"><table class="table">
        <thead><tr><th><input type="checkbox" data-check-all="ids[]" aria-label="Tümünü seç"></th><th>Marka / model</th><th>Ürün</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr><td><input type="checkbox" name="ids[]" value="<?= (int) $row['id'] ?>"></td><td><?= e($row['brand_name'] . ' ' . $row['model_name']) ?></td>
                <td><a href="<?= e(url('/yonetim/urunler/' . $row['product_id'])) ?>"><?= e($row['product_name']) ?></a></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="3" class="muted">Kontrol bekleyen otomatik eşleşme yok.</td></tr><?php endif; ?>
        </tbody>
    </table></section>
</form>
