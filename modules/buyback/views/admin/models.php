<?php /** @var array $rows @var array $brands @var int $brand @var string $q @var array $policy */
echo $this->render('buyback::admin/_tabs', ['active' => 'modeller']);
$fmt = fn($v) => (float) $v > 0 ? number_format((float) $v, 0, ',', '.') : ''; ?>
<div class="alert alert-info">Sıfır fiyatı girilen modellerde müşteri formda tahmini aralığı hemen görür. Fiyatı boş modellerde talep yine alınır, teklifi siz verirsiniz.
    Her fiyatın nereden alındığını ve tarihini kaydedin; fiyatlar değiştikçe Excel ile toplu güncelleyebilirsiniz.</div>
<section class="card">
    <div class="card-head"><h2>Excel ya da CSV ile toplu güncelle</h2><a class="btn" href="<?= e(url('/yonetim/robotunu-sat/modeller/disari-aktar')) ?>">Mevcut listeyi indir (CSV)</a></div>
    <form class="form upload-row" method="post" action="<?= e(url('/yonetim/robotunu-sat/modeller/aktar')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Dosya (xlsx ya da csv)<input type="file" name="file" accept=".xlsx,.csv" required></label>
        <button class="btn btn-primary">Yükle</button>
    </form>
    <p class="help">Sütunlar: <code>marka</code>, <code>model</code>, <code>sifir_fiyat</code>, <code>cikis_yili</code>, <code>kaynak</code>, <code>tarih</code>. Olmayan marka ve modeller eklenir, var olanların fiyatı güncellenir. En kolayı listeyi indirip düzenleyip geri yüklemek.</p>
</section>
<div class="toolbar">
    <form method="get" action="<?= e(url('/yonetim/robotunu-sat/modeller')) ?>" class="inline-form">
        <select name="marka"><option value="">Bütün markalar</option><?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $brand === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select>
        <input name="q" value="<?= e($q) ?>" placeholder="Model ara">
        <label class="check small"><input type="checkbox" name="fiyat" value="yok" <?= $missing ? 'checked' : '' ?>> Fiyatı girilmemiş</label>
        <button class="btn">Süz</button>
    </form>
</div>
<section class="card">
    <h2>Yeni model ekle</h2>
    <form class="form" method="post" action="<?= e(url('/yonetim/robotunu-sat/modeller')) ?>">
        <?= csrf_field() ?>
        <div class="grid-3">
            <label>Marka<select name="brand_id"><option value="">Seçin</option><?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $brand === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
            <label>ya da yeni marka<input name="new_brand" maxlength="80"></label>
            <label>Model adı<input name="name" maxlength="120" required></label>
            <label>Sıfır fiyatı (TL)<input name="new_price" inputmode="numeric"></label>
            <label>Çıkış yılı<input name="release_year" inputmode="numeric" maxlength="4"></label>
            <label>Fiyat kaynağı<input name="price_source" maxlength="190" placeholder="ör. marka resmi mağazası"></label>
        </div>
        <input type="hidden" name="active" value="1"><button class="btn btn-primary">Ekle</button>
    </form>
</section>
<section class="card">
    <table class="table">
        <thead><tr><th>Marka</th><th>Model</th><th>Sıfır fiyatı</th><th>Yıl</th><th>Kaynak ve tarih</th><th>Örnek: iyi, kutulu, faturalı</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $m): $ex = (float) $m['new_price'] > 0 ? app()->container->get('buyback')->estimate((float) $m['new_price'], 'good', ['box', 'invoice'], (int) $m['release_year']) : null; ?>
            <tr class="<?= $m['active'] ? '' : 'is-muted' ?>">
                <td><?= e($m['brand']) ?></td>
                <td colspan="6">
                    <form class="inline-form" method="post" action="<?= e(url('/yonetim/robotunu-sat/modeller')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="brand_id" value="<?= (int) $m['brand_id'] ?>">
                        <input name="name" value="<?= e($m['name']) ?>" style="width:180px" aria-label="Model">
                        <input name="new_price" value="<?= e($fmt($m['new_price'])) ?>" placeholder="Sıfır fiyatı" inputmode="numeric" style="width:110px" aria-label="Sıfır fiyatı">
                        <input name="release_year" value="<?= (int) $m['release_year'] ?: '' ?>" placeholder="Yıl" style="width:64px" aria-label="Çıkış yılı">
                        <input name="price_source" value="<?= e($m['price_source']) ?>" placeholder="Kaynak" style="width:160px" aria-label="Fiyat kaynağı">
                        <span class="muted small"><?= $m['price_date'] ? e(date('d.m.Y', strtotime((string) $m['price_date']))) : '' ?></span>
                        <span class="small"><?= $ex ? e(money($ex['min'])) . ' - ' . e(money($ex['max'])) : '<span class="muted">fiyat yok</span>' ?></span>
                        <label class="check small"><input type="checkbox" name="active" value="1" <?= $m['active'] ? 'checked' : '' ?>> Listede</label>
                        <button class="btn btn-sm">Kaydet</button>
                        <button class="btn btn-sm btn-danger" name="delete" value="1" data-confirm="Model silinsin mi?">Sil</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="muted">Model bulunamadı.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
