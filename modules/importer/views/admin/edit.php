<?php
/** @var array $s @var array $targets @var array $multi @var array $categoryOptions @var array $brands @var array $rounding @var array $runs @var int $products @var array $rates */
use Sp\Modules\Importer\Importer;
use Sp\Modules\Importer\View;
$o = $s['options'];
$d = $s['detected'];
$fields = $d['fields'] ?? [];
$opt = fn(string $k) => e((string) ($o[$k] ?? ''));
$chk = fn(string $k) => !empty($o[$k]) ? 'checked' : '';
$running = $runs && in_array($runs[0]['status'], ['queued', 'running'], true);
?>
<div class="toolbar">
    <?php if ($running): ?>
        <a class="btn btn-primary" href="<?= e(url('/yonetim/aktarim/calisma/' . $runs[0]['id'])) ?>">Çalışıyor: <?= (int) $runs[0]['processed'] ?>/<?= (int) $runs[0]['total'] ?> ›</a>
    <?php else: ?>
        <form method="post" action="<?= e(url('/yonetim/aktarim/' . $s['id'] . '/calistir')) ?>"><?= csrf_field() ?><button class="btn btn-primary" <?= $fields ? '' : 'disabled' ?>>Aktarımı başlat</button></form>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/yonetim/aktarim/' . $s['id'] . '/analiz')) ?>"><?= csrf_field() ?><button class="btn">Kaynağı yeniden incele</button></form>
    <a class="btn btn-ghost" href="<?= e(url('/yonetim/aktarim')) ?>">‹ Tüm kaynaklar</a>
    <span class="muted small"><?= e(app()->container->get('importer')->types()[$s['type']] ?? $s['type']) ?> · <?= (int) ($d['count'] ?? 0) ?> ürün kaynakta · <?= $products ?> ürün sitede bağlı<?= !empty($d['at']) ? ' · son inceleme ' . e($d['at']) : '' ?></span>
</div>

<?php if (!empty($d['preview'])): ?>
<section class="card">
    <div class="card-head"><h2>Sitede böyle görünecek</h2><span class="muted small">ilk <?= count($d['preview']) ?> ürün, mevcut kurallarla hesaplandı</span></div>
    <div class="table-wrap"><table class="table"><thead><tr><th></th><th>Ürün adı</th><th>Marka</th><th>Kategori</th><th class="right">Kaynak fiyat</th><th class="right">Satış fiyatı</th><th class="right">Stok</th><th class="right">Görsel</th></tr></thead><tbody>
    <?php foreach ($d['preview'] as $p): ?>
        <tr>
            <td><?php if ($p['image'] !== ''): ?><img class="preview-img" src="<?= e($p['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?></td>
            <td><?= e($p['name']) ?><div class="muted small"><?= e($p['sku']) ?></div></td>
            <td><?= e($p['brand']) ?: '<span class="muted">—</span>' ?></td>
            <td class="small"><?= e($p['category']) ?: '<span class="muted">—</span>' ?></td>
            <td class="right"><?= $p['source_price'] !== null ? e(number_format((float) $p['source_price'], 2, ',', '.') . ' ' . $p['currency']) : '<span class="text-danger">yok</span>' ?></td>
            <td class="right"><strong><?= $p['price'] !== null ? e(money((float) $p['price'])) : '<span class="text-danger">hesaplanamadı</span>' ?></strong>
                <?php if ($p['compare'] > 0): ?><div class="muted small"><s><?= e(money((float) $p['compare'])) ?></s></div><?php endif; ?></td>
            <td class="right"><?= $p['stock'] === null ? '<span class="muted">' . (int) $o['in_stock_qty'] . '*</span>' : (int) $p['stock'] ?></td>
            <td class="right"><?= (int) $p['images'] ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <p class="help">* Kaynakta stok bilgisi yoksa ürün "<?= (int) $o['in_stock_qty'] ?> adet stokta" kabul edilir. Fiyat hesaplanamıyorsa aşağıdan fiyat alanını ya da döviz kurunu kontrol edin.</p>
</section>
<?php endif; ?>

<form class="form" method="post" action="<?= e(url('/yonetim/aktarim/' . $s['id'])) ?>">
<?= csrf_field() ?>
<div class="layout-2">
<div>
    <section class="card">
        <div class="card-head"><h2>Alan eşleştirme</h2><span class="muted small">kendiliğinden yapıldı, yanlış olanı değiştirin</span></div>
        <?php if (!$fields): ?><p class="muted">Kaynak henüz okunamadı. Adresi ya da dosyayı kontrol edip "Kaynağı yeniden incele"ye basın.</p><?php else: ?>
        <table class="table map-table"><thead><tr><th>Sitedeki alan</th><th>Kaynaktaki alan</th><th>Örnek</th></tr></thead><tbody>
        <?php foreach ($targets as $t => $label):
            $cur = (array) ($s['mapping'][$t] ?? []);
            $isMulti = in_array($t, $multi, true);
            $auto = isset($d['auto'][$t]) && (array) $d['auto'][$t] == $cur; ?>
            <tr>
                <td><?= e($label) ?><?php if ($auto && $cur): ?> <span class="badge badge-info" title="Otomatik bulundu">oto</span><?php endif; ?></td>
                <td><select name="map_<?= e($t) ?><?= $isMulti ? '[]' : '' ?>" <?= $isMulti ? 'multiple size="' . min(5, max(2, count($cur) + 1)) . '"' : '' ?>>
                    <?php if (!$isMulti): ?><option value="">— Kullanma —</option><?php endif; ?>
                    <?php foreach ($fields as $f => $sample): ?><option value="<?= e((string) $f) ?>" <?= in_array((string) $f, array_map('strval', $cur), true) ? 'selected' : '' ?>><?= e((string) $f) ?></option><?php endforeach; ?>
                </select></td>
                <td class="muted small sample"><?php foreach ($cur as $f): ?><?= e(mb_substr((string) ($fields[$f] ?? ''), 0, 80)) ?><br><?php endforeach; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
        <p class="help">Görseller, kategori ve varyant için birden çok alan seçebilirsiniz (Ctrl ile). Kategori alanları sırayla birleştirilir: Ana kategori › Alt kategori.
            Varyant için "Varyant grubu" alanı gerekir: aynı gruptaki satırlar tek ürünün seçenekleri olur.</p>
        <?php endif; ?>
    </section>

    <?php if ($s['category_map']): ?>
    <section class="card">
        <div class="card-head"><h2>Kategori eşleştirme</h2><span class="muted small"><?= count($s['category_map']) ?> kaynak kategorisi</span></div>
        <table class="table map-table"><thead><tr><th>Kaynaktaki kategori</th><th>Sitedeki kategori</th></tr></thead><tbody>
        <?php foreach ($s['category_map'] as $key => $cid): $h = substr(sha1((string) $key), 0, 12); ?>
            <tr><td><?= e((string) $key) ?><?php if (isset($d['categories'][$key])): ?> <span class="muted small">(<?= (int) $d['categories'][$key] ?>)</span><?php endif; ?>
                    <input type="hidden" name="catkey[<?= $h ?>]" value="<?= e((string) $key) ?>"></td>
                <td><select name="cat[<?= $h ?>]">
                    <option value="0" <?= (int) $cid === 0 ? 'selected' : '' ?>>Otomatik: aynı adlı kategori, yoksa oluştur</option>
                    <option value="-1" <?= (int) $cid === -1 ? 'selected' : '' ?>>Bu kategoriyi aktarma</option>
                    <?php foreach ($categoryOptions as $id => $name): ?><option value="<?= (int) $id ?>" <?= (int) $cid === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                </select></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <p class="help">Yeni kategoriler aktarım sırasında listeye kendiliğinden eklenir. Bir kez seçtiğiniz eşleştirme sonraki aktarımlarda da kullanılır.</p>
    </section>
    <?php endif; ?>

    <section class="card">
        <h2>Fiyatlandırma</h2>
        <div class="grid-3">
            <label>Kâr marjı (%)<input name="opt_default_percent" value="<?= $opt('default_percent') ?>" inputmode="decimal"></label>
            <label>Sabit ek (TL)<input name="opt_default_fixed" value="<?= $opt('default_fixed') ?>" inputmode="decimal"></label>
            <label>Yuvarlama<select name="opt_rounding"><?php foreach ($rounding as $k => $v): ?><option value="<?= e($k) ?>" <?= $o['rounding'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
            <label>Hesap neye göre<select name="opt_price_base">
                <option value="auto" <?= $o['price_base'] === 'auto' ? 'selected' : '' ?>>Alış fiyatı varsa ona, yoksa satış fiyatına</option>
                <option value="cost" <?= $o['price_base'] === 'cost' ? 'selected' : '' ?>>Alış / bayi fiyatına</option>
                <option value="price" <?= $o['price_base'] === 'price' ? 'selected' : '' ?>>Kaynaktaki satış fiyatına</option></select></label>
            <label>Kaynaktaki para birimi<select name="opt_currency"><?php foreach (['TRY' => 'TL', 'USD' => 'Dolar', 'EUR' => 'Euro', 'GBP' => 'Sterlin'] as $k => $v): ?><option value="<?= $k ?>" <?= $o['currency'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
            <label>KDV yoksa varsayılan (%)<input name="opt_default_vat" value="<?= $opt('default_vat') ?>" inputmode="numeric"></label>
        </div>
        <label class="check"><input type="checkbox" name="opt_prices_include_vat" value="1" <?= $chk('prices_include_vat') ?>> Kaynaktaki fiyatlar KDV dahil (işaretli değilse KDV eklenir)</label>
        <div class="grid-3">
            <label>Üstü çizili fiyat<select name="opt_compare_mode">
                <option value="source" <?= $o['compare_mode'] === 'source' ? 'selected' : '' ?>>Kaynaktaki piyasa fiyatı</option>
                <option value="percent" <?= $o['compare_mode'] === 'percent' ? 'selected' : '' ?>>Satış fiyatının % fazlası</option>
                <option value="none" <?= $o['compare_mode'] === 'none' ? 'selected' : '' ?>>Gösterme</option></select></label>
            <label>Üstü çizili için % fazla<input name="opt_compare_percent" value="<?= $opt('compare_percent') ?>" inputmode="decimal"></label>
        </div>
        <h3>Özel kurallar</h3>
        <p class="help">Yukarıdan aşağı ilk uyan kural kullanılır; hiçbiri uymazsa yukarıdaki marj geçerlidir. Fiyat aralığı alış fiyatının TL ve KDV dahil karşılığına göre bakılır.</p>
        <table class="table"><thead><tr><th>Kategori</th><th>Marka</th><th>En az TL</th><th>En çok TL</th><th>Marj %</th><th>Ek TL</th></tr></thead><tbody>
        <?php $rows = $s['rules']; for ($i = 0; $i < count($s['rules']) + 3; $i++): $rr = $rows[$i] ?? []; ?>
            <tr>
                <td><select name="rules[<?= $i ?>][category_id]"><option value="0">Tümü</option><?php foreach ($categoryOptions as $id => $name): ?><option value="<?= (int) $id ?>" <?= (int) ($rr['category_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></td>
                <td><input name="rules[<?= $i ?>][brand]" value="<?= e((string) ($rr['brand'] ?? '')) ?>" list="imp-brands" placeholder="Tümü"></td>
                <td><input name="rules[<?= $i ?>][min]" value="<?= e((string) ($rr['min'] ?? '')) ?>" inputmode="decimal" size="6"></td>
                <td><input name="rules[<?= $i ?>][max]" value="<?= e((string) ($rr['max'] ?? '')) ?>" inputmode="decimal" size="6"></td>
                <td><input name="rules[<?= $i ?>][percent]" value="<?= e((string) ($rr['percent'] ?? '')) ?>" inputmode="decimal" size="5"></td>
                <td><input name="rules[<?= $i ?>][fixed]" value="<?= e((string) ($rr['fixed'] ?? '')) ?>" inputmode="decimal" size="5"></td>
            </tr>
        <?php endfor; ?>
        </tbody></table>
        <datalist id="imp-brands"><?php foreach ($brands as $b): ?><option value="<?= e($b['name']) ?>"><?php endforeach; ?></datalist>
        <?php if ($o['currency'] !== 'TRY' && empty($rates[$o['currency']])): ?><p class="text-danger"><?= e($o['currency']) ?> kuru yok. Ürün aktarımı sayfasından kuru girin ya da TCMB'den güncelleyin.</p><?php endif; ?>
    </section>
</div>
<aside>
    <section class="card">
        <h2>Kaynak</h2>
        <label>Ad<input name="name" value="<?= e($s['name']) ?>" maxlength="120" required></label>
        <label>Tedarikçi<input name="supplier" value="<?= e($s['supplier']) ?>" maxlength="120"></label>
        <?php if (isset(Importer::TYPES[$s['type']])): ?>
        <label><?= $s['type'] === 'site' ? 'Site haritası adresi' : 'Adres' ?><input name="url" type="url" value="<?= e($s['url']) ?>" maxlength="1000" placeholder="Boşsa yüklenen dosya kullanılır"></label>
        <?php else: ?><input type="hidden" name="url" value="<?= e($s['url']) ?>"><?php endif; ?>
        <?php if ($s['type'] === 'xml'): ?><label>Ürün düğümü<input name="item_path" value="<?= e($s['item_path']) ?>" placeholder="otomatik"></label><?php else: ?><input type="hidden" name="item_path" value=""><?php endif; ?>
        <?php if ($s['type'] === 'site'): ?>
            <label>Ürün adresi kalıbı<input name="opt_site_pattern" value="<?= $opt('site_pattern') ?>" placeholder="ör. /urun/"></label>
            <label>Sayfalar arası bekleme (ms)<input name="opt_site_delay_ms" value="<?= $opt('site_delay_ms') ?>" inputmode="numeric"></label>
        <?php else: ?><input type="hidden" name="opt_site_pattern" value="<?= $opt('site_pattern') ?>"><input type="hidden" name="opt_site_delay_ms" value="<?= $opt('site_delay_ms') ?>"><?php endif; ?>
        <label>Otomatik güncelleme<select name="schedule_minutes"><?php foreach (View::SCHEDULES as $m => $l): ?><option value="<?= $m ?>" <?= (int) $s['schedule_minutes'] === $m ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $s['active'] ? 'checked' : '' ?>> Kaynak açık</label>
        <?php if ($s['file_path'] !== '' && $s['url'] === ''): ?><p class="muted small">Yüklü dosya: <?= e($s['file_path']) ?></p><?php endif; ?>
    </section>
    <section class="card">
        <h2>Yeni ürünler</h2>
        <label class="check"><input type="checkbox" name="opt_create_new" value="1" <?= $chk('create_new') ?>> Yeni ürünleri ekle</label>
        <label class="check"><input type="checkbox" name="opt_new_active" value="1" <?= $chk('new_active') ?>> Eklenince hemen yayında olsun</label>
        <label>Ürün adının başına ekle<input name="opt_name_prefix" value="<?= $opt('name_prefix') ?>" maxlength="60" placeholder="ör. Süpürgeci"></label>
        <label>Ürün durumu<select name="opt_item_condition"><?php foreach (['new' => 'Sıfır', 'used' => 'İkinci el', 'refurbished' => 'Yenilenmiş'] as $k => $v): ?><option value="<?= $k ?>" <?= $o['item_condition'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
        <label>Kategorisi yoksa<select name="opt_base_category_id"><option value="0">Kategorisiz</option><?php foreach ($categoryOptions as $id => $name): ?><option value="<?= (int) $id ?>" <?= (int) $o['base_category_id'] === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label class="check"><input type="checkbox" name="opt_create_categories" value="1" <?= $chk('create_categories') ?>> Sitede olmayan kategorileri oluştur</label>
        <label class="check"><input type="checkbox" name="opt_create_brands" value="1" <?= $chk('create_brands') ?>> Sitede olmayan markaları oluştur</label>
        <label class="check"><input type="checkbox" name="opt_skip_without_image" value="1" <?= $chk('skip_without_image') ?>> Görseli olmayanları ekleme</label>
        <label class="check"><input type="checkbox" name="opt_skip_out_of_stock_new" value="1" <?= $chk('skip_out_of_stock_new') ?>> Stokta olmayanları ekleme</label>
    </section>
    <section class="card">
        <h2>Var olan ürünler</h2>
        <label class="check"><input type="checkbox" name="opt_update_price" value="1" <?= $chk('update_price') ?>> Fiyatı güncelle (fiyatı kilitli ürünler hariç)</label>
        <label class="check"><input type="checkbox" name="opt_update_stock" value="1" <?= $chk('update_stock') ?>> Stoğu güncelle</label>
        <label class="check"><input type="checkbox" name="opt_update_name" value="1" <?= $chk('update_name') ?>> Adı güncelle</label>
        <label class="check"><input type="checkbox" name="opt_update_description" value="1" <?= $chk('update_description') ?>> Açıklama ve özellikleri güncelle</label>
        <label class="check"><input type="checkbox" name="opt_update_category" value="1" <?= $chk('update_category') ?>> Kategoriyi güncelle</label>
        <label class="check"><input type="checkbox" name="opt_update_images" value="1" <?= $chk('update_images') ?>> Görselleri kaynaktakilerle değiştir</label>
        <label>Stok yoksa kaç adet sayılsın<input name="opt_in_stock_qty" value="<?= $opt('in_stock_qty') ?>" inputmode="numeric"></label>
        <label>Kaynaktaki stok 1 ise<select name="opt_stock_binary">
            <option value="auto" <?= $o['stock_binary'] === 'auto' ? 'selected' : '' ?>>Otomatik anla<?= ($o['stock_binary'] === 'auto' && isset($o['stock_binary_detected'])) ? ($o['stock_binary_detected'] ? ' (şu an: stokta var sayılıyor)' : ' (şu an: gerçek adet sayılıyor)') : '' ?></option>
            <option value="yes" <?= $o['stock_binary'] === 'yes' ? 'selected' : '' ?>>Stokta var demek (yukarıdaki adet kullanılır)</option>
            <option value="no" <?= $o['stock_binary'] === 'no' ? 'selected' : '' ?>>Gerçekten 1 adet</option></select></label>
        <label>Bu adedin altındaki stok 0 sayılsın<input name="opt_min_stock" value="<?= $opt('min_stock') ?>" inputmode="numeric"></label>
        <label>Kaynakta artık olmayan ürünler<select name="opt_missing">
            <option value="stock0" <?= $o['missing'] === 'stock0' ? 'selected' : '' ?>>Stoğu 0 yap</option>
            <option value="passive" <?= $o['missing'] === 'passive' ? 'selected' : '' ?>>Yayından kaldır</option>
            <option value="none" <?= $o['missing'] === 'none' ? 'selected' : '' ?>>Dokunma</option></select></label>
        <p class="help">Dosya yarım ya da bozuk gelirse (önceki ürünlerin yarısından azı görünürse) hiçbir ürün kapatılmaz.</p>
    </section>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
</aside>
</div>
</form>

<div class="layout-2">
<section class="card">
    <h2>Son çalıştırmalar</h2>
    <?php if (!$runs): ?><p class="muted">Henüz çalıştırılmadı.</p><?php else: ?>
    <table class="table"><thead><tr><th>Tarih</th><th>Durum</th><th class="right">Yeni</th><th class="right">Güncel.</th><th class="right">Değişmedi</th><th class="right">Hata</th><th></th></tr></thead><tbody>
    <?php foreach ($runs as $run): ?>
        <tr><td><?= e(date('d.m.Y H:i', strtotime((string) $run['created_at']))) ?> <span class="muted small"><?= $run['trigger'] === 'schedule' ? 'otomatik' : ($run['trigger'] === 'api' ? 'API' : 'elle') ?></span></td>
            <td><?= e(View::status($run['status'])) ?></td><td class="right"><?= (int) $run['created'] ?></td><td class="right"><?= (int) $run['updated'] ?></td>
            <td class="right"><?= (int) $run['unchanged'] ?></td><td class="right"><?= (int) $run['errors'] ? '<span class="text-danger">' . (int) $run['errors'] . '</span>' : 0 ?></td>
            <td><a href="<?= e(url('/yonetim/aktarim/calisma/' . $run['id'])) ?>">Ayrıntı ›</a></td></tr>
    <?php endforeach; ?>
    </tbody></table><?php endif; ?>
</section>
<aside>
    <?php if (isset(Importer::TYPES[$s['type']]) && $s['type'] !== 'site'): ?>
    <section class="card">
        <h2>Yeni dosya yükle</h2>
        <form class="form" method="post" action="<?= e(url('/yonetim/aktarim/' . $s['id'] . '/dosya')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="file" name="file" accept=".xml,.xlsx,.csv,.txt" required>
            <p class="help">Yüklenen dosya adresin yerine geçer. Eşleştirmeler korunur.</p>
            <div class="form-actions"><button class="btn">Yükle ve incele</button></div>
        </form>
    </section>
    <?php endif; ?>
    <section class="card">
        <h2>Kaynağı sil</h2>
        <form method="post" action="<?= e(url('/yonetim/aktarim/' . $s['id'] . '/sil')) ?>" onsubmit="return confirm('Kaynak silinsin mi? Aktarılmış ürünler sitede kalır.')">
            <?= csrf_field() ?><p class="help">Aktarılmış ürünler silinmez, yalnızca bu kaynağın güncellemesi durur.</p><button class="btn btn-danger">Kaynağı sil</button>
        </form>
    </section>
</aside>
</div>
