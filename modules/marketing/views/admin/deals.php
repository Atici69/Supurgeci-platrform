<?php /** @var array $rows @var array|null $edit @var array|null $product @var array $auto @var array $autoStats @var array $next @var array $categoryOptions */
$d = $edit ?? ['id' => 0, 'product_id' => $product['id'] ?? 0, 'name' => $product['name'] ?? '', 'sku' => $product['sku'] ?? '', 'deal_price' => '', 'starts_at' => date('Y-m-d H:00:00', time() + 3600),
    'ends_at' => date('Y-m-d H:00:00', time() + 7200), 'stock_limit' => 0, 'title' => '', 'status' => 'scheduled'];
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : '';
$excluded = array_flip(array_filter(array_map('intval', explode(',', (string) $auto['exclude'])))); ?>
<div class="layout-2">
<section class="card">
    <h2>Saatlik fırsatlar</h2>
    <p class="muted small">Fırsat başlayınca ürünün fiyatı fırsat fiyatına iner, eski fiyat üstü çizili görünür ve ana sayfadaki fırsat bölümünde geri sayımla gösterilir.
        Süre dolunca ya da fırsat stoğu bitince eski fiyat kendiliğinden geri gelir. Pazaryerlerine fırsat fiyatı gönderilmez.</p>
    <div id="deal-list" data-url="<?= e(url('/yonetim/firsatlar?parca=liste')) ?>"><?= app()->view()->render('marketing::admin/deals-table', ['rows' => $rows]) ?></div>
    <p class="muted small">Liste 30 saniyede bir kendiliğinden yenilenir; biten fırsatı "Tekrar başlat" ile aynı ayarlarla yeniden açabilirsiniz.</p>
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
<section class="card">
    <h2>Otomatik fırsat sırası</h2>
    <p class="muted small">Açıkken fırsat alanı hiç boş kalmaz: bir ürünün süresi dolunca ya da fırsat stoğu bitince sıradaki ürün kendiliğinden başlar.
        Ürünler sırayla gelir (hiç fırsata girmeyenler önce), liste bitince baştan döner. Fırsat fiyatı alış fiyatının altına inmez.</p>
    <?php if (!$autoStats['ready']): ?><p class="alert alert-warning">Bu özellik için Sistem › Modüller › <b>Veritabanı güncellemelerini uygula</b> düğmesine basın.</p><?php endif; ?>
    <p class="small"><b><?= (int) $autoStats['running'] ?></b> otomatik fırsat yayında · sırada <b><?= (int) $autoStats['eligible'] ?></b> uygun ürün
        <?php if ($autoStats['no_cost']): ?><br><span class="muted"><?= (int) $autoStats['no_cost'] ?> ürünün alış fiyatı girilmediği için sıraya alınmadı.</span><?php endif; ?></p>
    <?php if ($next && $auto['enabled'] === '1'): ?><p class="muted small">Sıradakiler: <?= e(implode(', ', array_map(fn($n) => mb_strimwidth((string) $n['name'], 0, 40, '…'), array_slice($next, 0, 3)))) ?></p><?php endif; ?>
    <form class="form" method="post" action="<?= e(url('/yonetim/firsatlar/otomatik')) ?>">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="enabled" value="1" <?= $auto['enabled'] === '1' ? 'checked' : '' ?>> Otomatik sıra açık</label>
        <div class="grid-2">
            <label>Aynı anda kaç ürün<input name="parallel" value="<?= (int) $auto['parallel'] ?>" inputmode="numeric"></label>
            <label>Her ürün kaç dakika<input name="minutes" value="<?= (int) $auto['minutes'] ?>" inputmode="numeric"></label>
            <label>En az indirim (%)<input name="min_pct" value="<?= (int) $auto['min_pct'] ?>" inputmode="numeric"></label>
            <label>En çok indirim (%)<input name="max_pct" value="<?= (int) $auto['max_pct'] ?>" inputmode="numeric"></label>
            <label>Alış fiyatının en az % kaç üstü<input name="min_margin" value="<?= (int) $auto['min_margin'] ?>" inputmode="numeric"></label>
            <label>Fırsat stoğu (0: ürün stoğu)<input name="stock" value="<?= (int) $auto['stock'] ?>" inputmode="numeric"></label>
        </div>
        <label>Başlık<input name="title" value="<?= e((string) $auto['title']) ?>" maxlength="120"></label>
        <label>Sıraya girmeyecek kategoriler (alt kategoriler de çıkar)
            <select name="exclude[]" multiple size="6"><?php foreach ($categoryOptions as $cid => $cname): ?><option value="<?= (int) $cid ?>" <?= isset($excluded[(int) $cid]) ? 'selected' : '' ?>><?= e($cname) ?></option><?php endforeach; ?></select></label>
        <label class="check"><input type="checkbox" name="no_cost" value="1" <?= $auto['no_cost'] === '1' ? 'checked' : '' ?>> Alış fiyatı girilmemiş ürünler de sıraya girsin</label>
        <p class="muted small">Stokta olmayan, pasif ve varyantlarının ayrı fiyatı olan ürünler sıraya girmez. Ana sayfadaki fırsat bölümü yayındaki fırsatların hepsini sağa doğru kayan bir şeritte gösterir (en çok 30).</p>
        <div class="form-actions"><button class="btn btn-primary">Kaydet</button></div>
    </form>
</section>
</aside>
</div>
<script>
(function () {
    var box = document.getElementById('deal-list');
    if (!box) return;
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function clocks() {
        box.querySelectorAll('.deal-left-time').forEach(function (el) {
            var s = Math.max(0, Math.floor((new Date(el.getAttribute('data-end')) - new Date()) / 1000));
            el.textContent = pad(Math.floor(s / 3600)) + ':' + pad(Math.floor(s % 3600 / 60)) + ':' + pad(s % 60);
        });
    }
    function reload() {
        if (document.hidden) return;
        fetch(box.getAttribute('data-url'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (html) { if (html && html.indexOf('<table') === 0) { box.innerHTML = html; clocks(); } })
            .catch(function () {});
    }
    clocks();
    setInterval(clocks, 1000);
    setInterval(reload, 30000);
})();
</script>
