<?php /** @var array $rows @var \Sp\Modules\Media\MediaService $media */ $wm = $media->watermark()?->config(); ?>
<div class="toolbar"><p class="muted">Ürün görseli filigranı: <b><?= !empty($wm['enabled']) ? 'açık' : 'kapalı' ?></b></p><a class="btn" href="<?= e(url('/yonetim/medya/filigran')) ?>">Filigran ayarları</a></div>
<section class="card">
    <form class="form upload-row" method="post" action="<?= e(url('/yonetim/medya/yukle')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Görsel yükle (JPG, PNG, WebP, GIF · en fazla 12 MB)<input type="file" name="files[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required></label>
        <button class="btn btn-primary">Yükle</button>
    </form>
    <p class="small muted">Yüklenen görseller güvenlik için yeniden kodlanır ve otomatik olarak 320, 800 ve 1600 piksellik WebP sürümleri üretilir.</p>
</section>
<div class="media-grid">
    <?php foreach ($rows as $m): ?>
        <figure class="card media-item">
            <img src="<?= e($media->url($m['path'], 'thumb')) ?>" alt="<?= e($m['alt']) ?>" loading="lazy">
            <figcaption class="small"><span title="<?= e($m['original_name']) ?>"><?= e(mb_strimwidth((string) $m['original_name'], 0, 28, '…')) ?></span>
                <span class="muted"><?= (int) $m['width'] ?>×<?= (int) $m['height'] ?> · <?= round($m['size'] / 1024) ?> KB</span></figcaption>
            <form method="post" action="<?= e(url('/yonetim/medya/' . $m['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Görsel silinsin mi?">Sil</button></form>
        </figure>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="muted">Henüz görsel yok.</p><?php endif; ?>
</div>
<?= $this->insert('system::pagination', get_defined_vars()) ?>
