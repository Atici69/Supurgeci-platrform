<?php /** @var array $policy @var array $limits @var array|null $example @var string $uploadMax @var string $postMax */
echo $this->render('buyback::admin/_tabs', ['active' => 'ayarlar']); ?>
<form class="form" method="post" action="<?= e(url('/yonetim/robotunu-sat/ayarlar')) ?>">
    <?= csrf_field() ?>
    <section class="card">
        <h2>Fiyat politikası</h2>
        <p class="help" style="margin:0 0 12px">Müşteri marka, model ve durumu seçince aralığı hemen görür. Üst sınır sıfır fiyatının durum oranı kadarıdır, alt sınır bundan aralık payı kadar puan aşağıdadır.
            <?php if ($example): ?>Şu ayarlarla sıfırı 35.000 TL olan, iyi durumdaki bir robot için müşteri <b><?= e(money($example['min'])) ?> - <?= e(money($example['max'])) ?></b> görür.<?php endif; ?></p>
        <h3>Durum oranları (sıfır fiyatının %'si)</h3>
        <div class="grid-4">
            <?php foreach ($policy['conditions'] as $code => $c): ?><label><?= e($c['label']) ?><input name="cond_<?= e($code) ?>" value="<?= e((string) $c['percent']) ?>" inputmode="decimal"></label><?php endforeach; ?>
        </div>
        <h3>Eksiklik kutucuklarının etkisi (puan; eksi değer fiyatı düşürür)</h3>
        <div class="grid-3">
            <?php foreach (array_filter($policy['options'], fn($o) => !empty($o['quick'])) as $code => $o): ?><label><?= e($o['label']) ?><input name="opt_<?= e($code) ?>" value="<?= e((string) $o['points']) ?>" inputmode="decimal"></label><?php endforeach; ?>
        </div>
        <h3>Sınırlar</h3>
        <div class="grid-3">
            <label>Aralık payı (puan, üst sınırın altına)<input name="range_percent" value="<?= e((string) $policy['range_percent']) ?>" inputmode="decimal"></label>
            <label>Yaş indirimi başlangıcı (yıl)<input name="age_free_years" value="<?= e((string) $policy['age_free_years']) ?>" inputmode="numeric"></label>
            <label>Sonraki her yıl için düşülen puan<input name="age_points_per_year" value="<?= e((string) $policy['age_points_per_year']) ?>" inputmode="decimal"></label>
            <label>En düşük oran (%)<input name="min_percent" value="<?= e((string) $policy['min_percent']) ?>" inputmode="decimal"></label>
            <label>En yüksek oran (%)<input name="max_percent" value="<?= e((string) $policy['max_percent']) ?>" inputmode="decimal"></label>
            <label>Yuvarlama (TL)<input name="round_to" value="<?= e((string) $policy['round_to']) ?>" inputmode="numeric"></label>
        </div>
    </section>
    <section class="card">
        <h2>Müşterinin yükleyebileceği dosyalar</h2>
        <div class="grid-3">
            <label>En fazla fotoğraf<input name="lim_max_photos" value="<?= (int) $limits['max_photos'] ?>" inputmode="numeric"></label>
            <label>Fotoğraf başına en fazla (MB)<input name="lim_photo_mb" value="<?= (int) $limits['photo_mb'] ?>" inputmode="numeric"></label>
            <label>Fotoğraflar küçültülür (uzun kenar, piksel)<input name="lim_photo_px" value="<?= (int) $limits['photo_px'] ?>" inputmode="numeric"></label>
            <label>En fazla video (0: video kapalı)<input name="lim_max_videos" value="<?= (int) $limits['max_videos'] ?>" inputmode="numeric"></label>
            <label>Video başına en fazla (MB)<input name="lim_video_mb" value="<?= (int) $limits['video_mb'] ?>" inputmode="numeric"></label>
        </div>
        <p class="help">Fotoğraflar telefonda gönderilmeden önce küçültülür, sunucuda yeniden işlenir ve konum bilgisi silinir. Sunucunuzun yükleme sınırı şu an dosya başına <?= e($uploadMax) ?>, form başına <?= e($postMax) ?>; video sınırını bunların üstüne çıkarırsanız hosting panelinden de yükseltmeniz gerekir.</p>
    </section>
    <button class="btn btn-primary">Kaydet</button>
</form>
