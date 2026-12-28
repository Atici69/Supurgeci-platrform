<?php
/** @var string $from @var string $to @var string $preset @var string $tab @var array $filters @var array $query @var array $totals @var int $online */
use Sp\Modules\Analytics\AdminController as AC;
use Sp\Modules\Analytics\Classifier;

$t = $totals;
$q = fn(array $over) => '?' . http_build_query(array_filter(array_merge($query, $over), fn($v) => $v !== null && $v !== ''));
$base = url('/yonetim/ziyaretci-analizi');
$n = fn($v) => number_format((float) $v, 0, ',', '.');
$pct = fn($v) => '%' . number_format((float) $v, 1, ',', '');
$dur = function ($s): string {
    $s = (int) round((float) $s);
    if ($s < 60) {
        return $s . ' sn';
    }
    return intdiv($s, 60) . ' dk' . ($s % 60 ? ' ' . ($s % 60) . ' sn' : '');
};
$filterKey = array_flip(AC::FILTERS);
$label = function (string $dim, $v): string {
    $v = (string) $v;
    if ($dim === 'medium') {
        return Classifier::mediumLabel($v);
    }
    if ($v === '') {
        return in_array($dim, ['region', 'city', 'country'], true) ? 'Bilinmiyor' : '—';
    }
    return $v;
};
/** Gruplu tablo: satıra tıklayınca o değerle süzer */
$table = function (string $dim, array $rows, string $title, bool $money = true) use ($q, $base, $n, $pct, $dur, $filterKey, $label): string {
    if (!$rows) {
        return '<section class="card"><div class="card-head"><h2>' . e($title) . '</h2></div><p class="muted">Bu dönemde kayıt yok.</p></section>';
    }
    $max = max(1, max(array_map(fn($r) => (int) $r['sessions'], $rows)));
    $key = $filterKey[$dim] ?? null;
    ob_start(); ?>
    <section class="card">
        <div class="card-head"><h2><?= e($title) ?></h2><span class="muted small"><?= $key ? 'satıra tıklayınca tüm rapor o değere göre süzülür' : '' ?></span></div>
        <div class="table-wrap"><table class="table"><thead><tr><th><?= e(\Sp\Modules\Analytics\Reports::DIMENSIONS[$dim] ?? '') ?></th><th class="right">Ziyaret</th><th class="right">Ziyaretçi</th>
            <th class="right" title="Tek sayfa görüp çıkanlar">Hemen çıkma</th><th class="right">Ort. süre</th><th class="right">Sepete ekleyen</th><th class="right">Sipariş</th>
            <?php if ($money): ?><th class="right">Ciro</th><?php endif; ?><th style="width:18%"></th></tr></thead><tbody>
        <?php foreach ($rows as $r): $v = (string) $r['label']; ?>
            <tr><td><?= $key ? '<a href="' . e($base . $q([$key => $v === '' ? null : $v, 'sayfa' => null])) . '">' . e($label($dim, $v)) . '</a>' : e($label($dim, $v)) ?>
                    <?= $dim === 'source' && !empty($r['medium']) ? ' <span class="badge badge-muted">' . e(Classifier::mediumLabel((string) $r['medium'])) . '</span>' : '' ?></td>
                <td class="right"><?= $n($r['sessions']) ?></td><td class="right"><?= $n($r['visitors']) ?></td><td class="right"><?= $pct($r['bounce_rate']) ?></td>
                <td class="right"><?= e($dur($r['avg_duration'])) ?></td><td class="right"><?= $n($r['carted']) ?> <span class="muted small"><?= $pct($r['cart_rate']) ?></span></td>
                <td class="right"><?= $n($r['paid']) ?><?= (int) $r['ordered'] > (int) $r['paid'] ? ' <span class="muted small" title="Ödemesi tamamlanmamış">+' . ((int) $r['ordered'] - (int) $r['paid']) . '</span>' : '' ?></td>
                <?php if ($money): ?><td class="right"><?= money((float) $r['revenue']) ?></td><?php endif; ?>
                <td><div class="progress"><span style="width:<?= round((int) $r['sessions'] / $max * 100) ?>%"></span></div></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </section>
    <?php return (string) ob_get_clean();
}; ?>
<form class="toolbar" method="get" action="<?= e($base) ?>">
    <select name="donem" onchange="this.form.querySelector('[data-custom]').hidden = this.value !== 'ozel'">
        <?php foreach (['bugun' => 'Bugün', 'dun' => 'Dün', 'son-7' => 'Son 7 gün', 'son-30' => 'Son 30 gün', 'bu-ay' => 'Bu ay', 'gecen-ay' => 'Geçen ay', 'son-90' => 'Son 90 gün', 'ozel' => 'Tarih seç'] as $k => $v): ?>
            <option value="<?= $k ?>" <?= $preset === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
    </select>
    <span data-custom <?= $preset === 'ozel' ? '' : 'hidden' ?>><input type="date" name="bas" value="<?= e($from) ?>"> – <input type="date" name="bit" value="<?= e($to) ?>"></span>
    <input type="hidden" name="sekme" value="<?= e($tab) ?>">
    <?php foreach (AC::FILTERS as $k => $col): if (isset($filters[$col])): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($filters[$col]) ?>"><?php endif; endforeach; ?>
    <button class="btn">Göster</button>
    <a class="btn btn-ghost" href="<?= e($base . '/disari-aktar' . $q([])) ?>">Ziyaretleri Excel/CSV indir</a>
    <span class="muted small"><?= e(date('d.m.Y', strtotime($from))) ?> – <?= e(date('d.m.Y', strtotime($to))) ?> · şu an sitede <strong><?= (int) $online ?></strong> kişi</span>
</form>
<?php $active = array_filter(AC::FILTERS, fn($col) => isset($filters[$col])); if ($active): ?>
    <p class="small">Süzgeç:
        <?php foreach ($active as $k => $col): ?>
            <span class="badge badge-info"><?= e((\Sp\Modules\Analytics\Reports::DIMENSIONS[$col] ?? $k) . ': ' . $label($col, $filters[$col])) ?> <a href="<?= e($base . $q([$k => null])) ?>" title="Kaldır">×</a></span>
        <?php endforeach; ?> <a href="<?= e($base . '?' . http_build_query(['donem' => $preset, 'sekme' => $tab, 'bas' => $preset === 'ozel' ? $from : null, 'bit' => $preset === 'ozel' ? $to : null])) ?>">tümünü kaldır</a></p>
<?php endif; ?>
<div class="tabs" style="margin:10px 0 14px;display:flex;gap:6px;flex-wrap:wrap">
    <?php foreach (AC::TABS as $k => $v): ?><a class="<?= $tab === $k ? 'is-active' : '' ?>" href="<?= e($base . $q(['sekme' => $k, 'sayfa' => null])) ?>"><?= e($v) ?></a><?php endforeach; ?>
</div>

<?php if ((int) $t['sessions'] === 0 && $tab !== 'ayarlar' && $tab !== 'yas'): ?>
    <div class="alert alert-warning">Bu dönemde kayıtlı ziyaret yok. Kayıt, ziyaretçi çerez çubuğunda "Kabul et" dedikten sonra başlar; modül yeni kurulduysa ilk veriler birkaç dakika içinde görünür. Panelde giriş yapmışken gezdiğiniz sayfalar sayılmaz (Ayarlar).</div>
<?php endif; ?>

<?php if ($tab !== 'ayarlar' && $tab !== 'yas'): ?>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">Ziyaretçi</span><strong><?= $n($t['visitors']) ?></strong><span class="muted small"><?= $n($t['new_visitors']) ?> ilk kez geldi · <?= $n($t['sessions']) ?> ziyaret</span></div>
    <div class="stat"><span class="stat-label">Sayfa görüntüleme</span><strong><?= $n($t['pageviews']) ?></strong><span class="muted small">ziyaret başına <?= e(number_format((float) $t['pages_per_session'], 1, ',', '')) ?> sayfa · ort. <?= e($dur($t['avg_duration'])) ?></span></div>
    <div class="stat"><span class="stat-label">Hemen çıkma</span><strong><?= $pct($t['bounce_rate']) ?></strong><span class="muted small">tek sayfa görüp çıkan · <?= $pct($t['mobile_rate']) ?> mobil</span></div>
    <div class="stat"><span class="stat-label">Sepete ekleyen</span><strong><?= $n($t['carted']) ?></strong><span class="muted small"><?= $n($t['favorited']) ?> ziyarette favori</span></div>
    <div class="stat"><span class="stat-label">Ödemesi alınan sipariş</span><strong><?= $n($t['paid']) ?></strong><span class="muted small">dönüşüm <?= e('%' . number_format((float) $t['conversion'], 2, ',', '')) ?> · <?= money((float) $t['revenue']) ?></span></div>
</div>
<?php endif; ?>

<?php if ($tab === 'ozet'): ?>
    <section class="card">
        <div class="card-head"><h2>Ziyaretten siparişe</h2><span class="muted small">her adımda kaç ziyaret kaldı · parantez: bir önceki adıma göre</span></div>
        <div class="table-wrap"><table class="table"><tbody>
        <?php foreach ($funnel as $f): ?>
            <tr><td style="width:28%"><?= e($f['label']) ?></td><td class="right" style="width:10%"><strong><?= $n($f['n']) ?></strong></td>
                <td class="right muted small" style="width:14%"><?= $pct($f['rate']) ?> (<?= $pct($f['step']) ?>)</td>
                <td><div class="progress"><span style="width:<?= max(0.5, $f['rate']) ?>%"></span></div></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if ((int) $t['carted'] > 0 && (int) $t['ordered'] < (int) $t['carted']): ?>
            <p class="small muted"><?= $n((int) $t['carted'] - (int) $t['ordered']) ?> ziyarette ürün sepete eklendi ama sipariş verilmedi. Hangi ürünlerin bırakıldığı Ürünler sekmesinde.</p>
        <?php endif; ?>
    </section>
    <?php $max = max(1, max(array_map(fn($d) => $d['sessions'], $daily))); ?>
    <section class="card">
        <div class="card-head"><h2>Günlere göre</h2><span class="muted small">mavi: ziyaret · yeşil: sepete ekleyen</span></div>
        <div style="display:flex;align-items:flex-end;gap:3px;height:150px;padding-top:8px;overflow-x:auto">
            <?php foreach ($daily as $d): ?>
                <div title="<?= e(date('d.m.Y', strtotime($d['day'])) . ': ' . $d['sessions'] . ' ziyaret, ' . $d['visitors'] . ' ziyaretçi, ' . $d['carted'] . ' sepet, ' . $d['ordered'] . ' sipariş') ?>"
                     style="flex:1;min-width:8px;height:100%;position:relative">
                    <div style="position:absolute;left:0;right:0;bottom:0;background:var(--blue);border-radius:3px 3px 0 0;height:<?= round($d['sessions'] / $max * 100, 1) ?>%;min-height:<?= $d['sessions'] ? 2 : 0 ?>px"></div>
                    <div style="position:absolute;left:25%;right:25%;bottom:0;background:var(--ok);border-radius:2px 2px 0 0;height:<?= round($d['carted'] / $max * 100, 1) ?>%"></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="muted small" style="display:flex;justify-content:space-between"><span><?= e(date('d.m', strtotime($from))) ?></span><span><?= e(date('d.m', strtotime($to))) ?></span></div>
    </section>
    <div class="grid-2">
        <?= $table('medium', $channels, 'Nereden geldiler') ?>
        <?= $table('device', $devices, 'Mobil mi masaüstü mü', false) ?>
    </div>
    <div class="grid-2">
        <?= $table('region', $regions, 'En çok ziyaret eden iller', false) ?>
        <section class="card">
            <div class="card-head"><h2>En çok bakılan ürünler</h2><a class="small" href="<?= e($base . $q(['sekme' => 'urunler'])) ?>">tümü</a></div>
            <?php if (!$top): ?><p class="muted">Bu dönemde ürün görüntüleme yok.</p><?php else: ?>
            <div class="table-wrap"><table class="table"><thead><tr><th>Ürün</th><th class="right">Bakan</th><th class="right">Sepet</th><th class="right">Favori</th></tr></thead><tbody>
            <?php foreach ($top as $p): ?>
                <tr><td><a href="<?= e(url('/yonetim/urunler/' . (int) $p['product_id'])) ?>"><?= e(mb_strimwidth($p['name'], 0, 60, '…')) ?></a></td>
                    <td class="right"><?= $n($p['viewers']) ?></td><td class="right"><?= $n($p['carters']) ?></td><td class="right"><?= $n($p['favorites']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
        </section>
    </div>

<?php elseif ($tab === 'kaynak'): ?>
    <?= $table('medium', $channels, 'Kanal') ?>
    <?= $table('source', $sources, 'Kaynak (site / uygulama / reklam)') ?>
    <?php if ($campaigns): ?><?= $table('campaign', $campaigns, 'Kampanyalar (utm_campaign)') ?><?php else: ?>
        <section class="card"><div class="card-head"><h2>Kampanyalar</h2></div>
            <p class="muted small">Reklam ve paylaşım bağlantılarınıza UTM etiketi eklerseniz her kampanya ayrı satırda görünür. Örnek:
                <code><?= e(url('/')) ?>?utm_source=instagram&amp;utm_medium=reels&amp;utm_campaign=yilbasi</code>. Google Ads otomatik etiketleme (gclid) açıksa reklam tıklamaları kampanya etiketi olmasa da "Reklam" olarak sayılır.</p></section>
    <?php endif; ?>
    <?php if ($referrers): ?><?= $table('referrer_host', $referrers, 'Yönlendiren siteler') ?><?php endif; ?>
    <p class="muted small">"Doğrudan": adresi yazarak, yer imiyle ya da yönlendiren bilgisi göndermeyen bir uygulamadan (ör. WhatsApp mesajı) gelenler. Instagram ve Facebook uygulama içi tarayıcıları kaynak göndermese de tarayıcı bilgisinden tanınır.</p>

<?php elseif ($tab === 'konum'): ?>
    <?php $unknown = 0; foreach ($regions as $r) { if ($r['label'] === '') { $unknown = (int) $r['sessions']; } } ?>
    <?php if ($unknown > 0 && (int) $t['sessions'] > 0 && $unknown / (int) $t['sessions'] > 0.3): ?>
        <div class="alert alert-warning">Ziyaretlerin <?= $pct($unknown / (int) $t['sessions'] * 100) ?> kadarında il bilinmiyor. İli bulmak için iki yol var (Ayarlar sekmesinde anlatılıyor): Cloudflare'de "Add visitor location headers" ayarını açmak (önerilen, tek tık) ya da il veritabanını indirmek<?= $geoRows ? ' (yüklü: ' . $n($geoRows) . ' satır)' : '' ?>.</div>
    <?php endif; ?>
    <div class="grid-2">
        <?= $table('region', $regions, 'İl') ?>
        <?= $table('city', $cities, 'İlçe / şehir', false) ?>
    </div>
    <?php if (count($countries) > 1): ?><?= $table('country', $countries, 'Ülke', false) ?><?php endif; ?>
    <p class="muted small">Konum IP adresinden yaklaşık olarak çıkarılır, IP adresinin kendisi saklanmaz. Mobil hatlarda il, operatörün çıkış noktasına göre (çoğunlukla İstanbul, Ankara ya da İzmir) görünebilir.<?= $geoRows ? ' IP Geolocation by <a href="https://db-ip.com" rel="noopener" target="_blank">DB-IP</a> (CC BY 4.0).' : '' ?></p>

<?php elseif ($tab === 'cihaz'): ?>
    <?= $table('device', $devices, 'Cihaz türü') ?>
    <div class="grid-2">
        <?= $table('os', $oses, 'İşletim sistemi', false) ?>
        <?= $table('browser', $browsers, 'Tarayıcı / uygulama', false) ?>
    </div>
    <div class="grid-2">
        <?php $hmax = max(1, max($timing['hours'])); ?>
        <section class="card"><div class="card-head"><h2>Saatlere göre ziyaret</h2><span class="muted small">reklam saatlerini ayarlamak için</span></div>
            <div style="display:flex;align-items:flex-end;gap:2px;height:120px">
                <?php foreach ($timing['hours'] as $h => $c): ?><div title="<?= sprintf('%02d:00', $h) ?> · <?= (int) $c ?> ziyaret" style="flex:1;background:var(--blue);border-radius:2px 2px 0 0;height:<?= round($c / $hmax * 100, 1) ?>%;min-height:<?= $c ? 2 : 0 ?>px"></div><?php endforeach; ?>
            </div>
            <div class="muted small" style="display:flex;justify-content:space-between"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div></section>
        <?php $wmax = max(1, max($timing['weekdays'])); $wd = [1 => 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar']; ?>
        <section class="card"><div class="card-head"><h2>Haftanın günlerine göre</h2></div>
            <table class="table"><tbody><?php foreach ($timing['weekdays'] as $d => $c): ?>
                <tr><td style="width:30%"><?= $wd[$d] ?></td><td class="right" style="width:12%"><?= $n($c) ?></td><td><div class="progress"><span style="width:<?= round($c / $wmax * 100) ?>%"></span></div></td></tr>
            <?php endforeach; ?></tbody></table></section>
    </div>

<?php elseif ($tab === 'urunler'): ?>
    <section class="card">
        <div class="card-head"><h2>Ürünler</h2>
            <span class="small">Sırala: <?php foreach (['views' => 'Görüntülenme', 'cart_qty' => 'Sepete eklenen adet', 'favorites' => 'Favori', 'sold' => 'Satılan', 'removed' => 'Sepetten çıkarılan'] as $k => $v): ?>
                <?= $sort === $k ? '<strong>' . $v . '</strong>' : '<a href="' . e($base . $q(['sira' => $k])) . '">' . $v . '</a>' ?> &nbsp;<?php endforeach; ?></span></div>
        <?php if (!$products): ?><p class="muted">Bu dönemde ürün hareketi yok.</p><?php else: ?>
        <div class="table-wrap"><table class="table"><thead><tr><th>Ürün</th><th class="right">Görüntülenme</th><th class="right">Bakan ziyaret</th><th class="right">Sepete ekleyen</th>
            <th class="right" title="Ürüne bakan ziyaretlerin yüzde kaçı sepete ekledi">Sepete dönüşüm</th><th class="right">Sepetten çıkarılan</th><th class="right">Favori</th>
            <th class="right" title="Favoriye eklemek isteyip üye girişi olmadığı için ekleyemeyen">Favori (girişsiz)</th><th class="right">Satılan</th><th class="right">Fiyat</th></tr></thead><tbody>
        <?php foreach ($products as $p): ?>
            <tr><td><a href="<?= e(url('/yonetim/urunler/' . (int) $p['product_id'])) ?>"><?= e(mb_strimwidth($p['name'], 0, 70, '…')) ?></a>
                    <?= $p['slug'] !== '' ? ' <a class="muted small" href="' . e(url('/urun/' . $p['slug'])) . '" target="_blank" rel="noopener">sitede</a>' : '' ?>
                    <?= $p['slug'] !== '' && (int) $p['stock'] <= 0 ? ' <span class="badge badge-warn">stok yok</span>' : '' ?></td>
                <td class="right"><?= $n($p['views']) ?></td><td class="right"><?= $n($p['viewers']) ?></td><td class="right"><?= $n($p['carters']) ?> <span class="muted small">(<?= $n($p['cart_qty']) ?> adet)</span></td>
                <td class="right"><?= $pct($p['cart_rate']) ?></td><td class="right"><?= $n($p['removed']) ?></td><td class="right"><?= $n($p['favorites']) ?></td><td class="right"><?= $n($p['favorite_login']) ?></td>
                <td class="right"><?= $n($p['sold']) ?></td><td class="right"><?= money((float) $p['price']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <div class="grid-2">
        <section class="card"><div class="card-head"><h2>Sepette bırakılan ürünler</h2><span class="muted small">sepete eklenip sipariş verilmeden çıkılan ziyaretler</span></div>
            <?php if (!$abandoned): ?><p class="muted">Bu dönemde yok.</p><?php else: ?>
            <div class="table-wrap"><table class="table"><thead><tr><th>Ürün</th><th class="right">Ziyaret</th><th class="right">Adet</th><th class="right">Tutar</th></tr></thead><tbody>
            <?php foreach ($abandoned as $a): ?>
                <tr><td><?= e(mb_strimwidth((string) ($a['name'] ?? ('#' . $a['product_id'])), 0, 60, '…')) ?></td><td class="right"><?= $n($a['sessions']) ?></td><td class="right"><?= $n($a['qty']) ?></td><td class="right"><?= money((float) $a['value']) ?></td></tr>
            <?php endforeach; ?></tbody></table></div>
            <p class="small"><a href="<?= e($base . $q(['sekme' => 'ziyaretler', 'durum' => 'birakan'])) ?>">Sepeti bırakan ziyaretleri tek tek gör</a></p><?php endif; ?>
        </section>
        <section class="card"><div class="card-head"><h2>Çok bakılıp az sepete eklenen</h2><span class="muted small">en az 10 ziyarette bakılmış, %3'ten az sepete eklenmiş</span></div>
            <?php if (!$weak): ?><p class="muted">Şimdilik yok (yeterli veri biriktiğinde burada listelenir).</p><?php else: ?>
            <div class="table-wrap"><table class="table"><thead><tr><th>Ürün</th><th class="right">Bakan</th><th class="right">Sepete dönüşüm</th><th class="right">Fiyat</th></tr></thead><tbody>
            <?php foreach ($weak as $p): ?>
                <tr><td><a href="<?= e(url('/yonetim/urunler/' . (int) $p['product_id'])) ?>"><?= e(mb_strimwidth($p['name'], 0, 60, '…')) ?></a></td><td class="right"><?= $n($p['viewers']) ?></td><td class="right"><?= $pct($p['cart_rate']) ?></td><td class="right"><?= money((float) $p['price']) ?></td></tr>
            <?php endforeach; ?></tbody></table></div>
            <p class="muted small">Bu ürünlerde fiyat, fotoğraf, açıklama ya da stok durumu gözden geçirilebilir.</p><?php endif; ?>
        </section>
    </div>

<?php elseif ($tab === 'sayfalar'): ?>
    <div class="grid-2">
        <?= $table('landing_path', $landing, 'Giriş sayfaları (siteye ilk açılan sayfa)') ?>
        <?= $table('exit_path', $exits, 'Çıkış sayfaları (siteden ayrılmadan önceki son sayfa)', false) ?>
    </div>
    <div class="grid-2">
        <section class="card"><div class="card-head"><h2>En çok görüntülenen sayfalar</h2></div>
            <?php if (!$pages): ?><p class="muted">Kayıt yok.</p><?php else: ?>
            <div class="table-wrap"><table class="table"><thead><tr><th>Sayfa</th><th class="right">Görüntülenme</th><th class="right">Ziyaret</th></tr></thead><tbody>
            <?php foreach ($pages as $p): ?><tr><td><a href="<?= e(url($p['path'])) ?>" target="_blank" rel="noopener"><?= e(mb_strimwidth($p['path'], 0, 70, '…')) ?></a></td><td class="right"><?= $n($p['views']) ?></td><td class="right"><?= $n($p['sessions']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?></section>
        <section class="card"><div class="card-head"><h2>Sitede aranan kelimeler</h2></div>
            <?php if (!$searches): ?><p class="muted">Bu dönemde arama yok.</p><?php else: ?>
            <div class="table-wrap"><table class="table"><thead><tr><th>Kelime</th><th class="right">Arama</th><th class="right">Ziyaret</th></tr></thead><tbody>
            <?php foreach ($searches as $s): ?><tr><td><a href="<?= e(url('/ara?q=' . rawurlencode((string) $s['term']))) ?>" target="_blank" rel="noopener"><?= e($s['term']) ?></a></td><td class="right"><?= $n($s['n']) ?></td><td class="right"><?= $n($s['sessions']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div><p class="muted small">Aranan ama sitede olmayan ürünler yeni ürün fikri verir.</p><?php endif; ?></section>
    </div>

<?php elseif ($tab === 'ziyaretler'): $rows = $list['rows']; $pages = max(1, (int) ceil($list['total'] / 50)); ?>
    <p class="small">Göster:
        <?php foreach (['' => 'Tümü', 'sepet' => 'Sepete ekleyenler', 'birakan' => 'Sepeti bırakanlar', 'siparis' => 'Sipariş verenler'] as $k => $v): ?>
            <?= (string) ($query['durum'] ?? '') === $k ? '<strong>' . $v . '</strong>' : '<a href="' . e($base . $q(['durum' => $k ?: null, 'sayfa' => null])) . '">' . $v . '</a>' ?> &nbsp;<?php endforeach; ?>
        <span class="muted">(<?= $n($list['total']) ?> ziyaret)</span></p>
    <section class="card">
        <?php if (!$rows): ?><p class="muted">Kayıt yok.</p><?php else: ?>
        <div class="table-wrap"><table class="table"><thead><tr><th>Zaman</th><th>Nereden</th><th>Konum</th><th>Cihaz</th><th>Giriş sayfası</th><th class="right">Sayfa</th><th class="right">Süre</th><th>Ne yaptı</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $s): ?>
            <tr><td class="nowrap"><?= e(date('d.m H:i', strtotime((string) $s['started_at']))) ?><?= (int) $s['is_new'] ? '' : ' <span class="badge badge-muted" title="Daha önce de gelmiş">tekrar</span>' ?></td>
                <td><?= e($s['source']) ?><br><span class="muted small"><?= e(Classifier::mediumLabel((string) $s['medium'])) ?><?= $s['campaign'] !== '' ? ' · ' . e($s['campaign']) : '' ?></span></td>
                <td><?= e($s['region'] !== '' ? $s['region'] : ($s['country'] !== '' ? $s['country'] : '—')) ?><?= $s['city'] !== '' && $s['city'] !== $s['region'] ? '<br><span class="muted small">' . e($s['city']) . '</span>' : '' ?></td>
                <td><?= e($s['device']) ?><br><span class="muted small"><?= e($s['os'] . ' · ' . $s['browser']) ?></span></td>
                <td class="small"><?= e(mb_strimwidth((string) $s['landing_path'], 0, 40, '…')) ?></td>
                <td class="right"><?= (int) $s['pageviews'] ?></td><td class="right nowrap"><?= e($dur($s['duration'])) ?></td>
                <td class="small"><?= (int) $s['product_views'] ? (int) $s['product_views'] . ' ürün ' : '' ?>
                    <?= (int) $s['cart_adds'] ? '<span class="badge badge-info">sepet ' . (int) $s['cart_adds'] . '</span> ' : '' ?>
                    <?= (int) $s['favorites'] ? '<span class="badge">favori ' . (int) $s['favorites'] . '</span> ' : '' ?>
                    <?= (int) $s['checkout'] && !(int) $s['order_id'] ? '<span class="badge badge-warn">ödemede bıraktı</span> ' : '' ?>
                    <?= !empty($s['order_number']) ? '<span class="badge ' . ($s['payment_status'] === 'paid' ? 'badge-ok' : 'badge-warn') . '">' . e($s['order_number']) . '</span>' : '' ?>
                    <?= trim((string) ($s['first_name'] ?? '')) !== '' ? '<br><span class="muted">üye: ' . e(trim($s['first_name'] . ' ' . $s['last_name'])) . '</span>' : '' ?></td>
                <td><a class="btn btn-ghost" href="<?= e($base . '/ziyaret/' . (int) $s['id']) ?>">Ayrıntı</a></td></tr>
        <?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <?php if ($pages > 1): ?><nav class="pager"><?php if ($page > 1): ?><a href="<?= e($base . $q(['sayfa' => $page - 1])) ?>">‹ Önceki</a><?php endif; ?>
        <span><?= (int) $page ?> / <?= (int) $pages ?></span><?php if ($page < $pages): ?><a href="<?= e($base . $q(['sayfa' => $page + 1])) ?>">Sonraki ›</a><?php endif; ?></nav><?php endif; ?>

<?php elseif ($tab === 'yas'): ?>
    <section class="card">
        <div class="card-head"><h2>Yaş ve cinsiyet</h2><span class="muted small">kaynak: Google Analytics 4</span></div>
        <p class="small">Sitenin kendisi ziyaretçinin yaşını ve cinsiyetini bilemez. Bu bilgi, Google'ın oturum açmış kullanıcılarından tahmin ettiği <strong>Google Analytics 4 demografi verisidir</strong>.
            Google, kişiyi tanınabilir kılmamak için küçük grupları gizler; bu yüzden az ziyaretli günlerde tablo boş ya da eksik görünebilir. Rakamlar kişi değil, GA4'ün "etkin kullanıcı" sayısıdır.</p>
        <?php if (!$gaConfigured): ?>
            <div class="alert alert-warning">Google Analytics bağlantısı kurulmamış. Ayarlar sekmesindeki adımları izleyin.</div>
        <?php elseif (!empty($demoError)): ?>
            <div class="alert alert-warning"><?= e($demoError) ?></div>
        <?php elseif (!empty($demo)): ?>
            <?php if ($demo['total'] === 0): ?><p class="muted">Bu dönem için GA4 demografi verisi yok. Google signals açık değilse ya da ziyaret azsa veri gelmez.</p><?php else: ?>
            <div class="grid-2">
                <div><h3>Yaş</h3><table class="table"><tbody><?php $am = max(1, max(array_column($demo['ages'], 'users'))); foreach ($demo['ages'] as $a): ?>
                    <tr><td style="width:30%"><?= e($a['label']) ?></td><td class="right" style="width:14%"><?= $n($a['users']) ?></td><td class="right muted small" style="width:12%"><?= $pct($a['users'] / max(1, $demo['total']) * 100) ?></td><td><div class="progress"><span style="width:<?= round($a['users'] / $am * 100) ?>%"></span></div></td></tr>
                <?php endforeach; ?></tbody></table></div>
                <div><h3>Cinsiyet</h3><table class="table"><tbody><?php foreach ($demo['genders'] as $g): ?>
                    <tr><td style="width:30%"><?= e($g['label']) ?></td><td class="right" style="width:14%"><?= $n($g['users']) ?></td><td class="right muted small"><?= $pct($g['users'] / max(1, $demo['total']) * 100) ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
            </div>
            <p class="muted small">Son güncelleme <?= e($demo['fetched_at']) ?> (6 saatte bir yenilenir).</p>
            <?php endif; ?>
            <form method="post" action="<?= e($base . '/yas-cinsiyet/yenile' . $q([])) ?>"><?= csrf_field() ?><button class="btn btn-ghost">Şimdi yenile</button></form>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'ayarlar'): $on = fn(string $k, string $d) => setting($k, $d) !== '0'; ?>
    <?php if (empty($canManage)): ?><div class="alert alert-warning">Ayarları değiştirme yetkiniz yok.</div><?php endif; ?>
    <form class="form" method="post" action="<?= e($base . '/ayarlar') ?>"><?= csrf_field() ?>
        <section class="card"><div class="card-head"><h2>Kayıt</h2></div>
            <label><input type="checkbox" name="analytics_enabled" value="1" <?= $on('analytics.enabled', '1') ? 'checked' : '' ?>> Ziyaretçi analizi açık</label>
            <label><input type="checkbox" name="analytics_require_consent" value="1" <?= $on('analytics.require_consent', '1') ? 'checked' : '' ?>> Yalnızca çerez çubuğunda "Kabul et" diyen ziyaretçileri say (KVKK için önerilen)</label>
            <p class="help">Kapatırsanız her ziyaretçi onay beklemeden sayılır. Kişisel Verileri Koruma Kurumu'nun çerez rehberine göre analiz çerezleri için açık rıza gerekir; kapatmadan önce hukuki görüş alın.</p>
            <label><input type="checkbox" name="analytics_skip_admins" value="1" <?= $on('analytics.skip_admins', '1') ? 'checked' : '' ?>> Panelde giriş yapmışken gezdiğim sayfaları sayma</label>
            <label>Kayıtları sakla (gün) <input type="number" name="analytics_retention_days" min="30" max="1095" value="<?= (int) setting('analytics.retention_days', '395') ?>"></label>
            <p class="help">Süresi dolan ziyaretler her gece silinir. Varsayılan 395 gün (13 ay).</p>
        </section>
        <section class="card"><div class="card-head"><h2>İl / ilçe bulma</h2></div>
            <p class="small"><strong>1. yol (önerilen):</strong> Cloudflare panelinde supurgeci.com.tr › <em>Rules › Settings › Managed Transforms</em> bölümünde <em>"Add visitor location headers"</em> ayarını açın. Ücretsizdir; açıldığı anda il ve ilçe görünmeye başlar.</p>
            <p class="small"><strong>2. yol:</strong> DB-IP'nin ücretsiz "IP to City Lite" veritabanının yalnızca Türkiye satırlarını sitenize indirir (yaklaşık 100-150 MB indirme, birkaç dakika sürer). <?= $geoRows ? 'Şu an yüklü: <strong>' . $n($geoRows) . '</strong> satır, son güncelleme ' . e(setting('analytics.geo_updated')) . '.' : 'Henüz yüklenmedi.' ?></p>
            <label><input type="checkbox" name="analytics_geo_auto" value="1" <?= setting('analytics.geo_auto', '0') === '1' ? 'checked' : '' ?>> İl veritabanını her ay kendiliğinden yenile</label>
        </section>
        <section class="card"><div class="card-head"><h2>Yaş ve cinsiyet (Google Analytics 4)</h2></div>
            <ol class="small">
                <li>Google Analytics'te <em>Yönetici › Veri toplama › Google signals</em> açık olmalı; <em>Ayarlar › Ölçüm ve reklam kodları</em> bölümünde GA4 ölçüm kimliği (G-...) girilmiş olmalı.</li>
                <li><a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a>'da bir proje açın, <em>Google Analytics Data API</em>'yi etkinleştirin.</li>
                <li><em>IAM › Hizmet hesapları</em>'nda bir hizmet hesabı oluşturun, <em>Anahtarlar › Anahtar ekle › JSON</em> ile dosyayı indirin.</li>
                <li>GA4'te <em>Yönetici › Mülk erişim yönetimi</em>'nde hizmet hesabının e-postasını <strong>Görüntüleyen</strong> olarak ekleyin.</li>
                <li>Mülk kimliğini (<em>Yönetici › Mülk ayrıntıları</em>, yalnızca rakamlar) ve JSON dosyasının içeriğini aşağıya yapıştırın.</li>
            </ol>
            <label>GA4 mülk kimliği <input name="analytics_ga4_property" value="<?= e(setting('analytics.ga4_property')) ?>" placeholder="123456789"></label>
            <label>Hizmet hesabı JSON anahtarı <textarea name="analytics_ga4_credentials" rows="4" placeholder='{"type": "service_account", ...}'></textarea></label>
            <p class="help"><?= $gaEmail !== '' ? 'Kayıtlı hizmet hesabı: <strong>' . e($gaEmail) . '</strong>. Değiştirmek için yenisini yapıştırın; boş bırakırsanız kayıtlı anahtar korunur. Anahtar şifrelenerek saklanır.' : 'Anahtar şifrelenerek saklanır ve bir daha gösterilmez.' ?></p>
            <?php if ($gaEmail !== ''): ?><label><input type="checkbox" name="analytics_ga4_remove" value="1"> Kayıtlı anahtarı sil</label><?php endif; ?>
        </section>
        <?php if (!empty($canManage)): ?><div class="form-actions"><button class="btn btn-primary">Kaydet</button></div><?php endif; ?>
    </form>
    <?php if (!empty($canManage)): ?>
        <form method="post" action="<?= e($base . '/il-veritabani') ?>" style="margin-top:12px"><?= csrf_field() ?><button class="btn btn-ghost">İl veritabanını şimdi indir (DB-IP Lite)</button>
            <span class="muted small">Zamanlanmış görev (cron) çalışıyor olmalı. Sonuç Sistem › Günlük kayıtları'nda görünür.</span></form>
    <?php endif; ?>
    <section class="card" style="margin-top:16px"><div class="card-head"><h2>Neler kaydediliyor</h2></div>
        <ul class="small">
            <li>Ziyaretçinin tarayıcısında rastgele bir kimlik (sp_v çerezi, 13 ay). Ad, e-posta, telefon ya da IP adresi kaydedilmez; üye girişi yapılmışsa ziyaret üyeyle eşleşir.</li>
            <li>Nereden geldiği (Google, reklam, Instagram, başka site, UTM kampanyası), ilk ve son sayfa, sayfa sayısı, kalma süresi.</li>
            <li>Cihaz türü, işletim sistemi, tarayıcı; IP'den çıkarılan ülke, il ve ilçe.</li>
            <li>Bakılan ürünler, sepete eklenen / çıkarılan ürünler, favoriler, sitede yapılan aramalar, ödeme sayfasına geçiş ve sipariş.</li>
        </ul>
        <p class="small">Çerez politikanıza eklenmesi önerilen metin kurulum notlarında (docs/ZIYARETCI-ANALIZI.md) yer alıyor.</p>
    </section>
<?php endif; ?>
