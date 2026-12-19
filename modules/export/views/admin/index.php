<?php /** @var array $zones @var array $rates @var array|null $edit @var array $stats */
$z = $edit ? $edit + ['rates_text' => implode("\n", array_map(fn($r) => rtrim(rtrim(number_format((float) $r['max_kg'], 2, ',', ''), '0'), ',') . ' kg; ' . number_format((float) $r['price'], 2, ',', ''), json_decode((string) $edit['rates'], true) ?: []))]
    : ['id' => 0, 'name' => '', 'countries' => '', 'currency' => 'EUR', 'rates_text' => "0,5 kg; 14,90\n1 kg; 18,90\n2 kg; 24,90\n5 kg; 39,90", 'carrier' => '', 'days_min' => 3, 'days_max' => 7, 'active' => 1, 'sort' => 0]; ?>
<div class="stat-grid">
    <div class="stat"><span class="stat-label">İhracata hazır ürün</span><strong><?= (int) $stats['ready'] ?> / <?= (int) $stats['active'] ?></strong><span class="muted small"><a href="<?= e(url('/yonetim/ihracat/eksikler')) ?>">Eksikleri gör</a></span></div>
    <div class="stat"><span class="stat-label">İngilizce adı olan</span><strong><?= (int) $stats['english'] ?></strong></div>
    <div class="stat"><span class="stat-label">Pilli ürün</span><strong><?= (int) $stats['battery'] ?></strong></div>
    <div class="stat"><span class="stat-label">Kur</span><strong class="small"><?php foreach ($rates as $c => $v): ?><?= e($c) ?> <?= e(number_format($v, 2, ',', '.')) ?> <?php endforeach; ?><?= $rates ? '' : 'yok' ?></strong></div>
</div>
<p class="help">Mikro ihracatta gönderiler ETGB ile, e-ihracata yetkili kargo firmaları (PTT, DHL, UPS gibi) üzerinden yapılır. Ürünlerin GTİP kodu, menşei ve ağırlığı ürün sayfasındaki
    "Yurt dışı satış" bölümünden girilir. Türkiye dışına satışta KDV alınmaz. GTİP kodları, ETGB tutar ve ağırlık sınırları ile IOSS kaydı için gümrük müşaviriniz ya da kargo firmanızla son kontrolü yapın.</p>
<div class="layout-2">
<div>
    <section class="card">
        <h2>Uluslararası kargo bölgeleri</h2>
        <?php if (!$zones): ?><p class="muted">Henüz bölge yok. Sağdan ülkeleri ve ağırlığa göre fiyatları girerek ekleyin (ör. "Avrupa Birliği": DE, FR, NL…).</p><?php else: ?>
        <table class="table"><thead><tr><th>Bölge</th><th>Ülkeler</th><th>Fiyat kademeleri</th><th>Süre</th><th></th></tr></thead><tbody>
        <?php foreach ($zones as $zz): ?>
            <tr><td><a href="?bolge=<?= (int) $zz['id'] ?>"><?= e($zz['name']) ?></a><?= $zz['active'] ? '' : ' <span class="badge">Kapalı</span>' ?><div class="muted small"><?= e($zz['carrier']) ?></div></td>
                <td class="small"><?= e(implode(', ', $zz['country_list'])) ?></td>
                <td class="small"><?php foreach ($zz['rates'] as $rr): ?><?= e(number_format((float) $rr['max_kg'], 1, ',', '')) ?> kg: <?= e(number_format((float) $rr['price'], 2, ',', '.') . ' ' . $zz['currency']) ?><br><?php endforeach; ?></td>
                <td class="small"><?= $zz['days_max'] ? (int) $zz['days_min'] . '-' . (int) $zz['days_max'] . ' gün' : '' ?></td>
                <td><form method="post" action="<?= e(url('/yonetim/ihracat/bolge/' . $zz['id'] . '/sil')) ?>" onsubmit="return confirm('Bölge silinsin mi?')"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">×</button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
</div>
<aside>
    <section class="card">
        <h2>Ayarlar</h2>
        <form class="form" method="post" action="<?= e(url('/yonetim/ihracat/ayarlar')) ?>">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="enabled" value="1" <?= setting('export.enabled') === '1' ? 'checked' : '' ?>> Yurt dışı satış açık</label>
            <label>Yurt dışı para birimi<select name="currency"><?php foreach (['EUR', 'USD', 'GBP'] as $c): ?><option <?= setting('export.currency', 'EUR') === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></label>
            <label>Yurt dışı fiyat farkı (%)<input name="markup_percent" value="<?= e(setting('export.markup_percent', '0')) ?>" inputmode="decimal"></label>
            <label>IOSS numarası (AB, 150 € altı)<input name="ioss" value="<?= e(setting('export.ioss')) ?>" placeholder="IM…"></label>
            <label class="check"><input type="checkbox" name="block_battery_alone" value="1" <?= setting('export.block_battery_alone', '1') === '1' ? 'checked' : '' ?>> Tek başına lityum bataryaları yurt dışına satma</label>
            <p class="help">Yurt dışı fiyatı: KDV hariç TL fiyat × (1 + fark) ÷ kur, ,99 ile biter.</p>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
        </form>
    </section>
    <section class="card">
        <h2><?= $z['id'] ? 'Bölgeyi düzenle' : 'Bölge ekle' ?></h2>
        <form class="form" method="post" action="<?= e(url('/yonetim/ihracat/bolge')) ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $z['id'] ?>">
            <label>Ad<input name="name" value="<?= e((string) $z['name']) ?>" placeholder="ör. Avrupa Birliği"></label>
            <label>Ülke kodları (virgülle, * tüm dünya)<textarea name="countries" rows="2" placeholder="DE, FR, NL, BE, AT"><?= e((string) $z['countries']) ?></textarea></label>
            <label>Ağırlığa göre fiyat (her satıra "en fazla kg; fiyat")<textarea name="rates" rows="5"><?= e((string) $z['rates_text']) ?></textarea></label>
            <div class="grid-2">
                <label>Para birimi<select name="currency"><?php foreach (['EUR', 'USD', 'GBP', 'TRY'] as $c): ?><option <?= $z['currency'] === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></label>
                <label>Kargo firması<input name="carrier" value="<?= e((string) $z['carrier']) ?>" placeholder="PTT, DHL…"></label>
                <label>En az gün<input name="days_min" value="<?= (int) $z['days_min'] ?>" inputmode="numeric"></label>
                <label>En çok gün<input name="days_max" value="<?= (int) $z['days_max'] ?>" inputmode="numeric"></label>
            </div>
            <label class="check"><input type="checkbox" name="active" value="1" <?= $z['active'] ? 'checked' : '' ?>> Açık</label>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button><?php if ($z['id']): ?> <a class="btn btn-ghost" href="?">Yeni</a><?php endif; ?></div>
        </form>
    </section>
</aside>
</div>
