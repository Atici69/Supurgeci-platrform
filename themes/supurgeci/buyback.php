<?php
/** Robotunu sat: önce fiyatı gör (marka, model, durum), sonra istersen robotunu gönder. @var array $catalog @var array $policy @var array $limits @var array|null $customer */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => $description]);
$name = old('name', $customer ? trim($customer['first_name'] . ' ' . $customer['last_name']) : '');
$quickOpts = array_filter($policy['options'], fn($o) => !empty($o['quick']));
$oldIn = (array) app()->session()->get('_old', []);
$oldOpts = array_map('strval', array_filter((array) ($oldIn['options'] ?? []), 'is_scalar'));
$data = ['catalog' => $catalog, 'policy' => ['conditions' => array_map(fn($c) => ['p' => (float) $c['percent']], $policy['conditions']),
    'options' => array_map(fn($o) => (float) $o['points'], $quickOpts),
    'range' => (float) $policy['range_percent'], 'min' => (float) $policy['min_percent'], 'max' => (float) $policy['max_percent'], 'round' => (float) $policy['round_to']],
    'limits' => $limits];
$hasError = (bool) app()->session()->get('_old');
?>
<?php $this->start('head') ?><script src="<?= e(asset('themes/supurgeci/assets/js/buyback.js')) ?>" defer></script><?php $this->stop() ?>
<div class="container shop-page bb-page">
    <header class="bb-hero">
        <h1>Robotunu sat</h1>
        <p>Markanı, modelini ve robotunun durumunu seç, Süpürgeci'nin alım fiyatını hemen gör. Uygunsa robotunu bize gönder.</p>
        <ol class="bb-steps"><li><b>1</b> Robotunu seç</li><li><b>2</b> Fiyatı hemen gör</li><li><b>3</b> Robotunu gönder</li><li><b>4</b> İncelensin, ödemeni al</li></ol>
    </header>
    <script type="application/json" id="bb-data"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <form class="bb-form" method="post" action="<?= e(url('/robotunu-sat')) ?>" enctype="multipart/form-data" data-bb-form <?= $hasError ? 'data-bb-open' : '' ?>>
        <?= csrf_field() ?>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <section class="box bb-quick">
            <h2>Robotun ne kadar eder?</h2>
            <div class="grid-2">
                <label>Marka
                    <select name="brand_id" data-bb-brand>
                        <option value="">Seçin</option>
                        <?php foreach ($catalog as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (int) old('brand_id') === $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
                        <option value="other" <?= old('brand_id') === 'other' ? 'selected' : '' ?>>Listede yok</option>
                    </select>
                </label>
                <label>Model
                    <select name="model_id" data-bb-model data-old="<?= (int) old('model_id') ?>"><option value="">Önce marka seçin</option></select>
                </label>
            </div>
            <div class="grid-2" data-bb-other hidden>
                <label>Marka<input name="brand_text" value="<?= e(old('brand_text')) ?>" maxlength="80" placeholder="ör. Roborock"></label>
                <label>Model<input name="model_text" value="<?= e(old('model_text')) ?>" maxlength="120" placeholder="ör. S7 MaxV Ultra"></label>
            </div>
            <p class="bb-label">Durumu</p>
            <div class="bb-conditions">
                <?php foreach ($policy['conditions'] as $code => $c): ?>
                    <label class="bb-cond"><input type="radio" name="condition" value="<?= e($code) ?>" <?= old('condition') === $code ? 'checked' : '' ?> required>
                        <span><b><?= e($c['label']) ?></b><small><?= e($c['desc']) ?></small></span></label>
                <?php endforeach; ?>
            </div>
            <?php if ($quickOpts): ?>
            <div class="bb-opts">
                <?php foreach ($quickOpts as $code => $o): ?>
                    <label class="bb-opt"><input type="checkbox" name="options[]" value="<?= e($code) ?>" <?= in_array($code, $oldOpts, true) ? 'checked' : '' ?>><span><?= e($o['label']) ?></span></label>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="bb-result" data-bb-result hidden aria-live="polite">
                <p class="bb-result-label" data-bb-result-label>Süpürgeci alım fiyatı</p>
                <p class="bb-price" data-bb-range></p>
                <p class="bb-result-note" data-bb-range-note></p>
                <p class="bb-disclaimer">Bu fiyat tahminidir ve bağlayıcı değildir. Son fiyat, robotunuz bize ulaşıp incelendikten sonra size bildirilir. Kabul etmezseniz robotunuzu geri göndeririz.</p>
                <button type="button" class="btn btn-primary btn-lg btn-block" data-bb-continue>Robotumu göndermek istiyorum</button>
            </div>
        </section>

        <div class="bb-send" data-bb-send>
            <section class="box">
                <h2>İletişim bilgileriniz</h2>
                <div class="grid-2">
                    <label>Ad soyad<input name="name" value="<?= e($name) ?>" required maxlength="120" autocomplete="name"></label>
                    <label>Telefon<input name="phone" type="tel" value="<?= e(old('phone', $customer['phone'] ?? '')) ?>" required autocomplete="tel" placeholder="05xx xxx xx xx"></label>
                </div>
                <div class="grid-2">
                    <label>E-posta<input name="email" type="email" value="<?= e(old('email', $customer['email'] ?? '')) ?>" required autocomplete="email"></label>
                    <label>Şehir<input name="city" value="<?= e(old('city')) ?>" maxlength="60" autocomplete="address-level1"></label>
                </div>
                <label>Eklemek istedikleriniz <span class="muted small">(isteğe bağlı)</span><textarea name="note" rows="2" maxlength="1000" placeholder="ör. 2 yıllık, kutusu ve faturası var"><?= e(old('note')) ?></textarea></label>
            </section>
            <section class="box">
                <h2>Fotoğraf ve video <span class="muted small">(isteğe bağlı)</span></h2>
                <p class="muted small">Robotun üstünden, altından ve şarj istasyonundan birkaç fotoğraf işlemi hızlandırır. En fazla <?= (int) $limits['max_photos'] ?> fotoğraf (her biri <?= (int) $limits['photo_mb'] ?> MB'a kadar)<?= $limits['max_videos'] ? ' ve ' . (int) $limits['max_videos'] . ' kısa video (' . (int) $limits['video_mb'] . ' MB\'a kadar)' : '' ?>.</p>
                <div class="grid-2">
                    <?php if ($limits['max_photos']): ?><label>Fotoğraflar<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" multiple data-bb-photos></label><?php endif; ?>
                    <?php if ($limits['max_videos']): ?><label>Video<input type="file" name="videos[]" accept="video/mp4,video/quicktime,video/webm" <?= $limits['max_videos'] > 1 ? 'multiple' : '' ?> data-bb-videos></label><?php endif; ?>
                </div>
                <p class="bb-file-msg small" data-bb-file-msg role="status"></p>
            </section>
            <section class="box">
                <label class="check"><input type="checkbox" name="accept_kvkk" value="1" required> Bilgilerimin bu talep için işlenmesine ilişkin <a href="<?= e(url('/sayfa/gizlilik-ve-kvkk')) ?>" target="_blank" rel="noopener">aydınlatma metnini</a> okudum.</label>
                <button class="btn btn-primary btn-lg btn-block" data-bb-submit>Talebimi gönder</button>
                <p class="muted small">Talebinizi aldığımızda gönderim adresini ve kargo bilgisini size iletiriz.</p>
            </section>
        </div>
    </form>
</div>
