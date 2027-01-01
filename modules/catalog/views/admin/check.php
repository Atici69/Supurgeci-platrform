<?php
/** @var string $tab @var array $types */
$tl = fn($v) => money((float) $v);
?>
<div class="toolbar">
    <a class="btn <?= $tab === 'kategori' ? 'btn-primary' : '' ?>" href="<?= e(url('/yonetim/urun-kontrol')) ?>">Kategoriler</a>
    <a class="btn <?= $tab === 'fiyat' ? 'btn-primary' : '' ?>" href="<?= e(url('/yonetim/urun-kontrol?sekme=fiyat')) ?>">Süpürge fiyatları</a>
    <a class="btn <?= $tab === 'piyasa' ? 'btn-primary' : '' ?>" href="<?= e(url('/yonetim/urun-kontrol?sekme=piyasa')) ?>">Piyasa fiyatı + kâr</a>
    <a class="btn <?= $tab === 'duzen' ? 'btn-primary' : '' ?>" href="<?= e(url('/yonetim/urun-kontrol?sekme=duzen')) ?>">Kategori düzeni</a>
    <a class="btn <?= $tab === 'aciklama' ? 'btn-primary' : '' ?>" href="<?= e(url('/yonetim/urun-kontrol?sekme=aciklama')) ?>">Açıklamalar</a>
</div>

<?php if ($tab === 'aciklama'): /** @var array $report @var bool $templateOn */ ?>
<section class="card">
    <div class="card-head"><h2>Bitişik yazılmış açıklamalar</h2><span class="muted"><?= number_format($report['total'], 0, ',', '.') ?> açıklama tarandı</span></div>
    <p>Bitişik yazılmış özellik metni (ör. "Ürün TipiDikey SüpürgeMaksimum güç500") <strong><?= number_format($report['glued'], 0, ',', '.') ?></strong> üründe,
        değerlere yapışmış "br" (ör. "30 dakikabr") <strong><?= number_format($report['br'], 0, ',', '.') ?></strong> üründe ayrıldı.</p>
    <p class="muted">Ürün sayfasında bu metinler "ad: değer" olarak Teknik özellikler tablosuna, kutu içeriği kendi bölümüne gider. Birim eklenmez, "0" ya da "-" yazan
        değerler gösterilmez, fazla boşluk ve noktalama çevresindeki boşluklar düzeltilir; sözcüklerin yazılışı değiştirilmez. Kayıtlı açıklamalar değişmez.
        Yeni eklenen ya da düzenlenen açıklamalarda özellik listeleri kayıtta da tabloya dönüşür.</p>
    <?php if (!$templateOn): ?><p><strong>Ürün açıklaması şablonu kapalı</strong> (Ayarlar › Vitrin). Düzeltmeler şablon açıkken görünür.</p><?php endif; ?>
    <?php if ($report['samples']): ?>
    <table class="table">
        <thead><tr><th>Ürün</th><th>Önce (kayıtlı metin)</th><th>Sayfada</th></tr></thead>
        <tbody><?php foreach ($report['samples'] as $s): ?>
            <tr><td><a href="<?= e(url('/yonetim/urunler/' . $s['id'])) ?>"><?= e($s['name']) ?></a></td><td class="small"><?= e($s['before']) ?></td><td class="small"><?= e($s['after']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'duzen'): /** @var array $plan @var bool $applied @var array $roots */ ?>
<section class="card">
    <div class="card-head"><h2>Beş ana kategori</h2><span class="muted"><?= $applied ? 'Uygulandı' : 'Henüz uygulanmadı' ?></span></div>
    <p class="muted">Vitrinde yalnızca şu ana kategoriler görünür: <?= e(implode(', ', array_map(fn($r) => $r[0], $roots))) ?>.
        Diğer ana kategoriler alt kategorileriyle birlikte bunlardan birinin altına taşınır; adresleri değişmez, ürün silinmez. Menüde gösterilmeyen ana kategoriler (ör. Hava Temizleyici Filtreleri) ayrı kalır.
        Yedek parçalar marka kategorisinde kalır ve adına bakılarak türüne göre (Fırçalar, Filtreler, Mop ve Paspas Bezleri, Toz Torbaları…) ayrıca listelenir.
        Tedarikçi güncellemesinden sonra türler kendiliğinden yeniden atanır.</p>
    <?php if ($plan): ?>
    <table class="table">
        <thead><tr><th>Şu anki ana kategori</th><th>Gideceği yer</th></tr></thead>
        <tbody>
        <?php foreach ($plan as $p): ?>
            <tr><td><?= e($p['name']) ?> <code class="muted small">/kategori/<?= e($p['slug']) ?></code></td><td><strong><?= e($p['to']) ?></strong></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?><p><strong>Bütün kategoriler beş ana kategorinin altında.</strong></p><?php endif; ?>
    <form method="post" action="<?= e(url('/yonetim/urun-kontrol/duzen')) ?>" style="margin-top:12px">
        <?= csrf_field() ?>
        <button class="btn btn-primary" data-confirm="Kategori düzeni uygulansın mı? Ürün silinmez."><?= $applied ? 'Düzeni ve parça türlerini yenile' : 'Düzeni uygula' ?></button>
    </form>
</section>

<?php elseif ($tab === 'piyasa'): /** @var array $devices @var string $listText @var ?string $lastBackup @var float $margin */ ?>
<section class="card">
    <div class="card-head"><h2>Piyasa fiyatına göre fiyatlandır</h2><span class="muted"><?= count($devices) ?> robot ve dikey süpürge yayında</span></div>
    <p class="muted">Her süpürge için piyasadaki en ucuz yeni ürün fiyatını (ör. Akakçe veya Cimri'deki en ucuz satıcı) her satıra
        <code>ürün no;fiyat</code> ya da <code>ürün adresi;fiyat</code> (ör. <code>https://…/urun/roborock-s8-pro;14995</code>) olarak yazın. Satış fiyatı = piyasa fiyatı + kâr oranı (x,90 ile yuvarlanır). Piyasa fiyatı alış maliyeti olarak kaydedilir,
        fiyat kilitlenir; XML güncellemesi bu fiyatları değiştirmez. Listede olmayan ürünler atlanır. Uygulamadan önce eski fiyatlar yedeklenir.</p>
    <form method="post" action="<?= e(url('/yonetim/urun-kontrol/piyasa')) ?>">
        <?= csrf_field() ?>
        <div class="grid-2">
            <label>Kâr oranı (%)<input type="text" name="margin" value="<?= e(rtrim(rtrim(number_format($margin, 2, ',', ''), '0'), ',')) ?>" inputmode="decimal"></label>
            <label class="check" style="align-self:end"><input type="checkbox" name="lock" value="1" checked> Fiyatı kilitle</label>
        </div>
        <label>Piyasa fiyatları<textarea name="prices" rows="10" placeholder="12345;13499&#10;roborock-s8-pro-akilli-robot-supurge-beyaz;14995"></textarea></label>
        <button class="btn btn-primary" data-confirm="Yazılan süpürgelerin fiyatı güncellensin mi?">Fiyatları uygula</button>
    </form>
    <?php if ($lastBackup): ?>
    <form method="post" action="<?= e(url('/yonetim/urun-kontrol/piyasa/geri-al')) ?>" style="margin-top:12px">
        <?= csrf_field() ?>
        <button class="btn" data-confirm="Son fiyat değişikliği geri alınsın mı?">Son değişikliği geri al</button>
        <span class="muted small">Yedek: <?= e($lastBackup) ?></span>
    </form>
    <?php endif; ?>
</section>
<section class="card">
    <div class="card-head"><h2>Süpürge listesi</h2><span class="muted">no;barkod;marka;ad;şu anki fiyat</span></div>
    <pre class="mono" style="max-height:420px;overflow:auto;white-space:pre-wrap;font-size:12px;margin:0"><?= e($listText) ?></pre>
</section>

<?php elseif ($tab === 'kategori'): /** @var array $suggestions @var int $total @var array $byTarget */ ?>

<section class="card">
    <div class="card-head"><h2>Kendi kategorisinde olmayan ürünler</h2><span class="muted"><?= (int) $total ?> ürün</span></div>
    <p class="muted">Ürün adına bakılarak bulunur: robot süpürgeler Robot Süpürgeler'e, dikey ve ıslak-kuru dikey süpürgeler Dikey Süpürgeler'e,
        yedek parça ve bataryalar kendi markasının kategorisine gider. Kategori yolu iki kez yazılmış ürünler ("A › B › C › A › B") doğru yere alınır.
        Türü anlaşılmayan ürünlere dokunulmaz. Boşalan kategoriler vitrinde kendiliğinden gizlenir, silinmez.</p>
    <?php if (!$total): ?>
        <p><strong>Tüm ürünler kendi kategorisinde.</strong></p>
    <?php else: ?>
        <div class="stats-inline">
            <?php foreach (array_slice($byTarget, 0, 8, true) as $name => $n): ?><span class="badge badge-muted"><?= e($name) ?>: <?= (int) $n ?></span> <?php endforeach; ?>
        </div>
        <form method="post" action="<?= e(url('/yonetim/urun-kontrol/kategori')) ?>" style="margin:14px 0">
            <?= csrf_field() ?><input type="hidden" name="all" value="1">
            <button class="btn btn-primary" data-confirm="<?= (int) $total ?> ürün önerilen kategoriye taşınsın mı?">Hepsini taşı (<?= (int) $total ?>)</button>
        </form>
        <form method="post" action="<?= e(url('/yonetim/urun-kontrol/kategori')) ?>">
            <?= csrf_field() ?>
            <table class="table">
                <thead><tr><th><input type="checkbox" data-check-all=".js-cat-id" aria-label="Tümünü seç"></th><th>Ürün</th><th>Tür</th><th>Şu an</th><th>Önerilen</th></tr></thead>
                <tbody>
                <?php foreach ($suggestions as $s): ?>
                    <tr>
                        <td><input type="checkbox" class="js-cat-id" name="ids[]" value="<?= (int) $s['id'] ?>" aria-label="Seç"></td>
                        <td><a href="<?= e(url('/yonetim/urunler/' . $s['id'])) ?>"><?= e($s['name']) ?></a><div class="muted"><?= e($s['why']) ?></div></td>
                        <td><?= e($types[$s['type']] ?? $s['type']) ?></td>
                        <td class="muted"><?= e($s['from_name']) ?></td>
                        <td><strong><?= e($s['to_name']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($total > count($suggestions)): ?><p class="muted">İlk <?= count($suggestions) ?> ürün gösteriliyor. "Hepsini taşı" tümünü kapsar.</p><?php endif; ?>
            <button class="btn">Seçilenleri taşı</button>
        </form>
    <?php endif; ?>
</section>

<?php elseif ($tab === 'fiyat'): /** @var array $report */ $rep = $report; ?>
<section class="card">
    <div class="card-head"><h2>Aynı ürünün pahalı kopyaları</h2><span class="muted"><?= count($rep['duplicates']) ?> ürün grubu · <?= (int) $rep['checked'] ?> süpürge tarandı</span></div>
    <p class="muted">Aynı barkod ya da aynı marka ve model koduyla birden fazla kez eklenmiş ürünler. En ucuzu (en uygun kaynak fiyatı + kâr) satışta kalır,
        pahalı kopyalar yayından kaldırılır. Ürünler silinmez.</p>
    <?php if (!$rep['duplicates']): ?><p><strong>Kopya ürün yok.</strong></p><?php else: ?>
    <form method="post" action="<?= e(url('/yonetim/urun-kontrol/yayindan-kaldir')) ?>">
        <?= csrf_field() ?>
        <table class="table">
            <thead><tr><th></th><th>Ürün</th><th class="right">Fiyat</th><th>Durum</th></tr></thead>
            <tbody>
            <?php foreach ($rep['duplicates'] as $g): ?>
                <tr><td></td><td><a href="<?= e(url('/yonetim/urunler/' . $g['keep']['id'])) ?>"><?= e($g['keep']['name']) ?></a></td><td class="right"><strong><?= $tl($g['keep']['price']) ?></strong></td><td><span class="badge badge-ok">Kalır</span></td></tr>
                <?php foreach ($g['drop'] as $d): ?>
                    <tr><td><input type="checkbox" name="ids[]" value="<?= (int) $d['id'] ?>" checked aria-label="Yayından kaldır"></td>
                        <td class="muted"><a href="<?= e(url('/yonetim/urunler/' . $d['id'])) ?>"><?= e($d['name']) ?></a></td><td class="right"><?= $tl($d['price']) ?></td><td><span class="badge badge-warn">Kopya</span></td></tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
        <button class="btn btn-primary" data-confirm="İşaretli kopyalar yayından kaldırılsın mı?">İşaretli kopyaları yayından kaldır</button>
    </form>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-head"><h2>Türüne göre çok pahalı süpürgeler</h2><span class="muted"><?= count($rep['outliers']) ?> ürün</span></div>
    <p class="muted">Aynı türdeki süpürgelerin ortanca fiyatının <?= str_replace('.', ',', (string) \Sp\Modules\Catalog\PriceAudit::OUTLIER_FACTOR) ?> katından pahalı olanlar.
        Genelde pazaryeri satıcılarının yüksek fiyatlı ilanlarından gelir. Ortanca fiyatlar:
        <?php foreach ($rep['medians'] as $t => $m): ?><span class="badge badge-muted"><?= e($types[$t] ?? $t) ?> <?= $tl($m) ?></span> <?php endforeach; ?></p>
    <?php if (!$rep['outliers']): ?><p><strong>Şüpheli fiyat yok.</strong></p><?php else: ?>
    <form method="post" action="<?= e(url('/yonetim/urun-kontrol/yayindan-kaldir')) ?>">
        <?= csrf_field() ?>
        <table class="table">
            <thead><tr><th><input type="checkbox" data-check-all=".js-out-id" aria-label="Tümünü seç"></th><th>Ürün</th><th>Tür</th><th class="right">Fiyat</th><th class="right">Ortancanın</th></tr></thead>
            <tbody>
            <?php foreach ($rep['outliers'] as $p): ?>
                <tr><td><input type="checkbox" class="js-out-id" name="ids[]" value="<?= (int) $p['id'] ?>" aria-label="Seç"></td>
                    <td><a href="<?= e(url('/yonetim/urunler/' . $p['id'])) ?>"><?= e($p['name']) ?></a></td>
                    <td><?= e($types[$p['type']] ?? $p['type']) ?></td>
                    <td class="right"><strong><?= $tl($p['price']) ?></strong></td>
                    <td class="right"><?= number_format($p['ratio'], 1, ',', '.') ?> katı</td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <button class="btn" data-confirm="Seçilen ürünler yayından kaldırılsın mı?">Seçilenleri yayından kaldır</button>
    </form>
    <?php endif; ?>
</section>
<?php endif; ?>
