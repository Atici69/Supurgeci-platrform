<?php /** @var array|null $b @var \Sp\Modules\Media\MediaService $media */ ?>
<form class="card form" method="post" action="<?= e(url('/yonetim/markalar/kaydet')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($b['id'] ?? 0) ?>">
    <div class="grid-2">
        <label>Marka adı<input id="b-name" name="name" value="<?= e($b['name'] ?? '') ?>" required maxlength="120"></label>
        <label>Adres (slug)<input name="slug" value="<?= e($b['slug'] ?? '') ?>" data-slug-from="#b-name"></label>
        <label>Sıra<input name="sort" value="<?= (int) ($b['sort'] ?? 0) ?>"></label>
        <label>Logo<input type="file" name="logo" accept="image/png,image/webp,image/jpeg"></label>
        <label>Kart rengi (yedek parça sayfasındaki marka adı)<input type="color" name="color" value="<?= e(($b['color'] ?? '') ?: '#0877b8') ?>"></label>
        <label>Kart görseli (isteğe bağlı, yatay ve beyaz zeminli parça fotoğrafı)<input type="file" name="card_image" accept="image/png,image/webp,image/jpeg"><small class="muted">Boş bırakılırsa markanın en çok satan parçalarının fotoğrafları kullanılır.</small></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($b['active'] ?? 1) ? 'checked' : '' ?>> Aktif</label>
        <label class="check"><input type="checkbox" name="featured" value="1" <?= !empty($b['featured']) ? 'checked' : '' ?>> Ana sayfa marka vitrininde göster</label>
    </div>
    <?php if (!empty($b['logo'])): ?><img class="thumb" style="width:120px;height:120px" src="<?= e($media->url($b['logo'], 'thumb')) ?>" alt=""><?php endif; ?>
    <?php if (!empty($b['card_image'])): ?><div><img style="max-width:320px;border-radius:10px" src="<?= e($media->url($b['card_image'], 'medium')) ?>" alt=""><label class="check"><input type="checkbox" name="remove_card_image" value="1"> Kart görselini kaldır</label></div><?php endif; ?>
    <label>Açıklama<textarea name="description" rows="4"><?= e($b['description'] ?? '') ?></textarea></label>
    <div class="grid-2">
        <label>SEO başlığı<input name="seo_title" value="<?= e($b['seo_title'] ?? '') ?>" maxlength="190"></label>
        <label>SEO açıklaması<input name="seo_description" value="<?= e($b['seo_description'] ?? '') ?>" maxlength="320"></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><a class="btn btn-ghost" href="<?= e(url('/yonetim/markalar')) ?>">Vazgeç</a></div>
</form>
