<?php /** @var array $sources @var array $rates @var string $ratesAt @var array $manual @var int $missingImages @var int $pendingImages */
$types = app()->container->get('importer')->types(); ?>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Aktarım kaynağı</span><strong><?= count($sources) ?></strong></div>
    <div class="stat"><span class="stat-label">Aktarımla gelen ürün</span><strong><?= array_sum(array_column($sources, 'products')) ?></strong></div>
    <div class="stat"><span class="stat-label">İndirilmeyi bekleyen görsel işi</span><strong><?= $pendingImages ?></strong></div>
    <div class="stat"><span class="stat-label">Görseli olmayan aktif ürün</span><strong><a href="<?= e(url('/yonetim/urunler?gorsel=yok')) ?>"><?= $missingImages ?></a></strong></div>
</div>
<div class="layout-2">
    <div>
        <section class="card">
            <div class="card-head"><h2>Kaynaklar</h2><a class="btn btn-ghost" href="<?= e(url('/yonetim/aktarim/disari-aktar')) ?>">Ürünleri Excel/CSV olarak indir</a></div>
            <?php if (!$sources): ?>
                <p class="muted">Henüz kaynak yok. Sağdan XML adresi, Excel/CSV dosyası ya da tedarikçi sitesi ekleyin; alanlar ve kategoriler kendiliğinden eşleştirilir.</p>
            <?php else: ?>
                <table class="table"><thead><tr><th>Kaynak</th><th>Tür</th><th class="right">Ürün</th><th>Otomatik</th><th>Son durum</th></tr></thead><tbody>
                <?php foreach ($sources as $s): $run = $s['run']; ?>
                    <tr>
                        <td><a href="<?= e(url('/yonetim/aktarim/' . $s['id'])) ?>"><strong><?= e($s['name']) ?></strong></a><?php if ($s['supplier']): ?><div class="muted small"><?= e($s['supplier']) ?></div><?php endif; ?></td>
                        <td><?= e($types[$s['type']] ?? $s['type']) ?></td>
                        <td class="right"><?= (int) $s['products'] ?></td>
                        <td><?= $s['active'] && $s['schedule_minutes'] > 0 ? 'Her ' . e(\Sp\Modules\Importer\View::every((int) $s['schedule_minutes'])) : '<span class="muted">Elle</span>' ?></td>
                        <td class="small"><?php if ($run && in_array($run['status'], ['queued', 'running'], true)): ?>
                                <a class="badge badge-warn" href="<?= e(url('/yonetim/aktarim/calisma/' . $run['id'])) ?>">Çalışıyor <?= (int) $run['processed'] ?>/<?= (int) $run['total'] ?></a>
                            <?php elseif ($s['last_status'] !== ''): ?>
                                <span class="<?= str_starts_with($s['last_status'], 'Hata') ? 'text-danger' : '' ?>"><?= e($s['last_status']) ?></span>
                                <?php if ($s['last_run_at']): ?><div class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $s['last_run_at']))) ?></div><?php endif; ?>
                            <?php else: ?><span class="muted">Hiç çalışmadı</span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table>
            <?php endif; ?>
        </section>
        <p class="help">Kaynaklar zamanı gelince kendiliğinden güncellenir: fiyat ve stok değişir, yeni ürünler eklenir, kaynakta artık olmayan ürünler stoksuz yapılır.
            Bunun için cPanel'de <code>cron.php</code> görevinin 5 dakikada bir çalışıyor olması gerekir. Elle düzelttiğiniz fiyatları korumak için üründe "Fiyatı kilitle"yi işaretleyin.</p>
    </div>
    <aside>
        <section class="card">
            <h2>Kaynak ekle</h2>
            <form class="form" method="post" action="<?= e(url('/yonetim/aktarim/yeni')) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <label>Ad<input name="name" maxlength="120" placeholder="ör. Robogil ürünleri"></label>
                <label>Tedarikçi<input name="supplier" maxlength="120" placeholder="ör. Robogil"></label>
                <label>Tür<select name="type" data-toggle-type>
                    <?php foreach (\Sp\Modules\Importer\Importer::TYPES as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
                </select></label>
                <label>Adres (XML/CSV/Excel bağlantısı ya da site haritası)<input name="url" type="url" maxlength="1000" placeholder="https://"></label>
                <label>veya dosya yükle<input type="file" name="file" accept=".xml,.xlsx,.csv,.txt"></label>
                <label>Ürün adresi kalıbı (yalnız tedarikçi sitesi)<input name="site_pattern" placeholder="ör. /urun/"></label>
                <p class="help">Tedarikçi sitesinde site haritası adresini girin (ör. https://site.com/sitemap.xml). Ürün bilgileri sayfalardaki standart ürün verisinden okunur.</p>
                <div class="form-actions"><button class="btn btn-primary">Ekle ve incele</button></div>
            </form>
        </section>
        <section class="card">
            <h2>Döviz kurları</h2>
            <p class="small">Kullanılan: <?php foreach ($rates as $c => $v): ?><strong><?= e($c) ?></strong> <?= e(number_format($v, 4, ',', '.')) ?> &nbsp; <?php endforeach; ?>
                <?php if (!$rates): ?><span class="text-danger">kur yok, dövizli ürünler aktarılmaz</span><?php endif; ?></p>
            <?php if ($ratesAt): ?><p class="muted small">TCMB son güncelleme: <?= e($ratesAt) ?></p><?php endif; ?>
            <form class="form" method="post" action="<?= e(url('/yonetim/aktarim/kurlar')) ?>">
                <?= csrf_field() ?>
                <p class="help">Boş bırakırsanız TCMB döviz satış kuru kendiliğinden kullanılır. Elle girilen kur her zaman önceliklidir.</p>
                <label>USD (elle)<input name="usd" value="<?= e($manual['usd']) ?>" inputmode="decimal"></label>
                <label>EUR (elle)<input name="eur" value="<?= e($manual['eur']) ?>" inputmode="decimal"></label>
                <label>GBP (elle)<input name="gbp" value="<?= e($manual['gbp']) ?>" inputmode="decimal"></label>
                <label class="check"><input type="checkbox" name="refresh" value="1" checked> TCMB kurlarını şimdi güncelle</label>
                <div class="form-actions"><button class="btn">Kaydet</button></div>
            </form>
        </section>
    </aside>
</div>
