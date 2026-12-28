<?php /** @var array $brands @var array $allBrands @var int $autoCount @var int $linkCount @var int $unlinked */ ?>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Cihaz modeli</span><strong><?= array_sum(array_map(fn($b) => count($b['models']), $brands)) ?></strong></div>
    <div class="stat"><span class="stat-label">Ürün-model bağlantısı</span><strong><?= $linkCount ?></strong></div>
    <div class="stat"><span class="stat-label">Kontrol bekleyen otomatik eşleşme</span><strong><?= $autoCount ?></strong></div>
    <div class="stat"><span class="stat-label">Hiçbir modele bağlı olmayan aktif ürün</span><strong><?= $unlinked ?></strong></div>
</div>
<div class="toolbar">
    <form method="post" action="<?= e(url('/yonetim/parca-bulucu/eslestir')) ?>"><?= csrf_field() ?><button class="btn btn-primary">Ürün adlarından eşleştir</button></form>
    <form method="post" action="<?= e(url('/yonetim/parca-bulucu/modelleri-al')) ?>" onsubmit="return confirm('Ürün adlarında geçen modeller (en az 2 parçası olanlar) model listesine eklenecek ve ürünler bağlanacak. Hiçbir şey silinmez. Devam edilsin mi?')"><?= csrf_field() ?><button class="btn">Modelleri ürün adlarından oluştur</button></form>
    <a class="btn" href="<?= e(url('/yonetim/parca-bulucu/otomatik')) ?>">Otomatik eşleşmeler (<?= $autoCount ?>)</a>
    <a class="btn btn-ghost" href="<?= e(url('/yedek-parca')) ?>" target="_blank" rel="noopener">Vitrinde gör ↗</a>
</div>
<p class="help">Parça asistanı (<a href="<?= e(url('/parca-asistani')) ?>" target="_blank" rel="noopener">/parca-asistani</a>) model listesi boş olsa da ürün adlarından çalışır. "Modelleri ürün adlarından oluştur" düğmesi bu modelleri listeye ekler; böylece ana sayfadaki marka/model seçici de dolar.</p>
<p class="help">Müşteri ana sayfadaki "Robotunuza uygun parçayı bulun" alanında marka ve model seçer, o modele bağlı ürünler listelenir.
    Ürün adında marka ve model geçiyorsa (ör. "Roborock S7 yan fırça") eşleşme kendiliğinden yapılır; yanlış olanları "Otomatik eşleşmeler"den kaldırabilirsiniz.</p>

<div class="layout-2">
    <div>
        <?php foreach ($brands as $b): ?>
            <section class="card">
                <div class="card-head"><h2><?= e($b['name']) ?></h2><span class="muted small"><?= count($b['models']) ?> model · <a href="<?= e(url('/yedek-parca/' . $b['slug'])) ?>" target="_blank" rel="noopener">/yedek-parca/<?= e($b['slug']) ?></a></span></div>
                <table class="table"><thead><tr><th>Model</th><th>Diğer adlar</th><th class="right">Ürün</th><th>Durum</th></tr></thead><tbody>
                <?php foreach ($b['models'] as $m): ?>
                    <tr><td><a href="<?= e(url('/yonetim/parca-bulucu/' . $m['id'])) ?>"><?= e($m['name']) ?></a></td><td class="muted small"><?= e($m['aliases']) ?></td>
                        <td class="right"><?= (int) $m['product_count'] ?></td><td><?= $m['active'] ? '<span class="badge badge-ok">Yayında</span>' : '<span class="badge">Kapalı</span>' ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
            </section>
        <?php endforeach; ?>
        <?php if (!$brands): ?><section class="card"><p class="muted">Henüz model yok. Sağdaki "Toplu ekle" alanına marka ve modelleri yapıştırarak başlayabilirsiniz.</p></section><?php endif; ?>
    </div>
    <aside>
        <section class="card">
            <h2>Model ekle</h2>
            <form class="form" method="post" action="<?= e(url('/yonetim/parca-bulucu/kaydet')) ?>">
                <?= csrf_field() ?>
                <label>Marka<select name="brand_id"><option value="0">— Seçin —</option><?php foreach ($allBrands as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
                <label>veya yeni marka<input name="new_brand" placeholder="ör. Roborock"></label>
                <label>Model adı<input name="name" required maxlength="120" placeholder="ör. S7 MaxV"></label>
                <label>Diğer adlar (virgülle)<input name="aliases" placeholder="ör. S7 Max V, S7MaxV"></label>
                <label class="check"><input type="checkbox" name="match" value="1" checked> Kaydettikten sonra ürün adlarından eşleştir</label>
                <div class="form-actions"><button class="btn btn-primary">Ekle</button></div>
            </form>
        </section>
        <section class="card">
            <h2>Toplu ekle</h2>
            <form class="form" method="post" action="<?= e(url('/yonetim/parca-bulucu/toplu')) ?>">
                <?= csrf_field() ?>
                <label>Her satıra bir model: <code>Marka; Model; diğer adlar</code><textarea name="lines" rows="10" placeholder="Roborock; S7; S7+&#10;Roborock; S7 MaxV; S7 Max V&#10;Dreame; L10s Ultra"></textarea></label>
                <p class="help">Excel'den iki sütunu kopyalayıp yapıştırabilirsiniz (sekme de ayırıcı sayılır). Var olan modeller atlanır, olmayan markalar oluşturulur.</p>
                <div class="form-actions"><button class="btn btn-primary">Ekle ve eşleştir</button></div>
            </form>
        </section>
    </aside>
</div>
