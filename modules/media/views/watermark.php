<?php /** @var array $cfg @var bool $hasImage @var string $custom @var string $sample */
use Sp\Modules\Media\Watermark; ?>
<div class="layout-2">
    <form class="form" method="post" action="<?= e(url('/yonetim/medya/filigran')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <section class="card">
            <h2>Filigran</h2>
            <label class="check"><input type="checkbox" name="enabled" value="1" <?= !empty($cfg['enabled']) ? 'checked' : '' ?>> Ürün görsellerine filigran bas</label>
            <p class="help">Filigran yalnızca sitede gösterilen ürün görsellerine basılır. Orijinal görseller olduğu gibi saklanır.
                Google Merchant feed'ine ve pazaryerlerine filigransız görsel gider, çünkü Google ve çoğu pazaryeri ürün görselinde logo ya da filigran kabul etmez. Slider, banner ve marka logoları da filigransız kalır.</p>
            <div class="grid-2">
                <label>Konum<select name="position"><?php foreach (Watermark::POSITIONS as $k => $l): ?><option value="<?= e($k) ?>" <?= $cfg['position'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                <label>Genişlik (görselin %'si)<input type="number" name="width_percent" min="5" max="80" value="<?= (int) $cfg['width_percent'] ?>"></label>
                <label>Görünürlük (%, düşük = daha silik)<input type="number" name="opacity" min="5" max="100" value="<?= (int) $cfg['opacity'] ?>"></label>
                <label>Kenar boşluğu (%)<input type="number" name="margin_percent" min="0" max="20" value="<?= (int) $cfg['margin_percent'] ?>"></label>
            </div>
        </section>
        <section class="card">
            <h2>Filigran görseli</h2>
            <p class="muted small"><?= $custom !== '' ? 'Yüklediğiniz görsel kullanılıyor.' : 'Şu an Süpürgeci logosu kullanılıyor.' ?></p>
            <label>Başka bir görsel yükle (saydam arka planlı PNG)<input type="file" name="image" accept="image/png"></label>
            <?php if ($custom !== ''): ?><label class="check"><input type="checkbox" name="reset_image" value="1"> Varsayılan Süpürgeci logosuna dön</label><?php endif; ?>
        </section>
        <button class="btn btn-primary">Kaydet</button>
    </form>
    <aside>
        <section class="card">
            <h2>Önizleme</h2>
            <?php if ($sample !== '' && $hasImage): ?>
                <img src="<?= e(url('/yonetim/medya/filigran/onizleme')) ?>?t=<?= time() ?>" alt="Filigranlı örnek ürün görseli" style="width:100%;border-radius:10px;border:1px solid var(--line)">
                <p class="muted small">Son eklenen ürün görseliyle, kaydedilmiş ayarlar gösterilir.</p>
            <?php else: ?><p class="muted">Önizleme için en az bir ürün görseli olmalı.</p><?php endif; ?>
        </section>
    </aside>
</div>
