<?php
/** Robotunu sat formu. @var array $catalog @var array $policy @var array $limits @var array|null $customer */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => $description]);
$name = old('name', $customer ? trim($customer['first_name'] . ' ' . $customer['last_name']) : '');
$data = ['catalog' => $catalog, 'policy' => ['conditions' => array_map(fn($c) => ['p' => (float) $c['percent']], $policy['conditions']),
    'options' => array_map(fn($o) => ['p' => (float) $o['points']], $policy['options']), 'range' => (float) $policy['range_percent'], 'ageFree' => (int) $policy['age_free_years'],
    'agePts' => (float) $policy['age_points_per_year'], 'min' => (float) $policy['min_percent'], 'max' => (float) $policy['max_percent'], 'round' => (float) $policy['round_to'], 'year' => (int) date('Y')],
    'limits' => $limits];
$oldInput = (array) app()->session()->get('_old', []);
$oldOptions = array_map('strval', (array) ($oldInput['options'] ?? []));
?>
<?php $this->start('head') ?><script src="<?= e(asset('themes/supurgeci/assets/js/buyback.js')) ?>" defer></script><?php $this->stop() ?>
<div class="container shop-page bb-page">
    <header class="bb-hero">
        <h1>Robotunu sat</h1>
        <p>Robot süpürgenizin markasını, modelini ve durumunu seçin, tahmini teklif aralığını hemen görün. Talebinizi gönderin, size dönelim.</p>
        <ol class="bb-steps"><li><b>1</b> Robotunu seç</li><li><b>2</b> Tahmini teklifi gör</li><li><b>3</b> Bize gönder, incelensin</li><li><b>4</b> Net teklifi onayla, ödemeni al</li></ol>
    </header>
    <script type="application/json" id="bb-data"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <form class="bb-form" method="post" action="<?= e(url('/robotunu-sat')) ?>" enctype="multipart/form-data" data-bb-form>
        <?= csrf_field() ?>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <div class="bb-grid">
            <div>
                <section class="box">
                    <h2>1. Robotunuz</h2>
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
                    <p class="muted small">Modelinizi bulamazsanız "Listede yok"u seçip yazın, ekibimiz fiyatlandırsın.</p>
                </section>
                <section class="box">
                    <h2>2. Durumu</h2>
                    <div class="bb-conditions">
                        <?php foreach ($policy['conditions'] as $code => $c): ?>
                            <label class="bb-cond"><input type="radio" name="condition" value="<?= e($code) ?>" <?= old('condition', 'good') === $code ? 'checked' : '' ?> required>
                                <span><b><?= e($c['label']) ?></b><small><?= e($c['desc']) ?></small></span></label>
                        <?php endforeach; ?>
                    </div>
                    <div class="bb-options">
                        <?php foreach ($policy['options'] as $code => $o): ?>
                            <label class="check"><input type="checkbox" name="options[]" value="<?= e($code) ?>" <?= in_array($code, $oldOptions, true) ? 'checked' : '' ?>> <?= e($o['label']) ?></label>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section class="box">
                    <h2>3. Fotoğraf ve video <span class="muted small">(isteğe bağlı)</span></h2>
                    <p class="muted small">Robotun üstünden, altından ve şarj istasyonundan birkaç fotoğraf teklifi hızlandırır. En fazla <?= (int) $limits['max_photos'] ?> fotoğraf (her biri <?= (int) $limits['photo_mb'] ?> MB'a kadar)<?= $limits['max_videos'] ? ' ve ' . (int) $limits['max_videos'] . ' kısa video (' . (int) $limits['video_mb'] . ' MB\'a kadar)' : '' ?>.</p>
                    <div class="grid-2">
                        <?php if ($limits['max_photos']): ?><label>Fotoğraflar<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" multiple data-bb-photos></label><?php endif; ?>
                        <?php if ($limits['max_videos']): ?><label>Video<input type="file" name="videos[]" accept="video/mp4,video/quicktime,video/webm" <?= $limits['max_videos'] > 1 ? 'multiple' : '' ?> data-bb-videos></label><?php endif; ?>
                    </div>
                    <p class="bb-file-msg small" data-bb-file-msg role="status"></p>
                </section>
                <section class="box">
                    <h2>4. İletişim bilgileriniz</h2>
                    <div class="grid-2">
                        <label>Ad soyad<input name="name" value="<?= e($name) ?>" required maxlength="120" autocomplete="name"></label>
                        <label>Telefon<input name="phone" type="tel" value="<?= e(old('phone', $customer['phone'] ?? '')) ?>" required autocomplete="tel" placeholder="05xx xxx xx xx"></label>
                    </div>
                    <div class="grid-2">
                        <label>E-posta<input name="email" type="email" value="<?= e(old('email', $customer['email'] ?? '')) ?>" required autocomplete="email"></label>
                        <label>Şehir<input name="city" value="<?= e(old('city')) ?>" maxlength="60" autocomplete="address-level1"></label>
                    </div>
                    <label>Eklemek istedikleriniz<textarea name="note" rows="3" maxlength="1000" placeholder="ör. 2 yıllık, yan fırça yeni değişti"><?= e(old('note')) ?></textarea></label>
                    <label class="check"><input type="checkbox" name="accept_kvkk" value="1" required> Bilgilerimin bu talep için işlenmesine ilişkin <a href="<?= e(url('/sayfa/kvkk')) ?>" target="_blank" rel="noopener">aydınlatma metnini</a> okudum.</label>
                </section>
            </div>
            <aside class="bb-side">
                <section class="box bb-estimate" data-bb-estimate>
                    <h2>Tahmini teklif</h2>
                    <p class="bb-range" data-bb-range>Robotunuzu seçin</p>
                    <p class="muted small" data-bb-range-note></p>
                    <p class="bb-disclaimer">Bu fiyat tahminidir ve bağlayıcı değildir. Net teklif, robotunuz bize ulaşıp incelendikten sonra verilir. Net teklifi kabul etmezseniz robotunuzu geri göndeririz.</p>
                    <button class="btn btn-primary btn-lg btn-block" data-bb-submit>Talebimi gönder</button>
                </section>
            </aside>
        </div>
    </form>
</div>
