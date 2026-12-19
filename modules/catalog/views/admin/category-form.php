<?php /** @var array|null $c @var array $options @var ?string $image @var \Sp\Modules\Media\MediaService $media */ ?>
<form class="card form" method="post" action="<?= e(url('/yonetim/kategoriler/kaydet')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($c['id'] ?? 0) ?>">
    <div class="grid-2">
        <label>Kategori adı<input id="c-name" name="name" value="<?= e($c['name'] ?? '') ?>" required maxlength="150"></label>
        <label>Adres (slug)<input name="slug" value="<?= e($c['slug'] ?? '') ?>" data-slug-from="#c-name"></label>
        <label>Üst kategori<select name="parent_id"><option value="0">— Ana kategori —</option>
            <?php foreach ($options as $id => $name): ?><option value="<?= (int) $id ?>" <?= (int) ($c['parent_id'] ?? 0) === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label>Sıra<input name="sort" value="<?= (int) ($c['sort'] ?? 0) ?>"></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($c['active'] ?? 1) ? 'checked' : '' ?>> Aktif</label>
        <label class="check"><input type="checkbox" name="in_menu" value="1" <?= ($c['in_menu'] ?? 1) ? 'checked' : '' ?>> Menüde göster</label>
    </div>
    <label>Kategori görseli (gerçek ürün fotoğrafı)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <?php if ($image): ?><img class="thumb" style="width:120px;height:120px" src="<?= e($media->url($image, 'thumb')) ?>" alt=""><?php endif; ?>
    <label>Açıklama (kategori sayfasının altında, SEO için)<textarea name="description" rows="5"><?= e($c['description'] ?? '') ?></textarea></label>
    <div class="grid-2">
        <label>SEO başlığı<input name="seo_title" value="<?= e($c['seo_title'] ?? '') ?>" maxlength="190"></label>
        <label>SEO açıklaması<input name="seo_description" value="<?= e($c['seo_description'] ?? '') ?>" maxlength="320"></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><a class="btn btn-ghost" href="<?= e(url('/yonetim/kategoriler')) ?>">Vazgeç</a></div>
</form>
