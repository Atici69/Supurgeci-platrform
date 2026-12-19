<?php /** @var array $p @var array $d */ ?>
<section class="card" style="max-width:900px">
    <h2><?= e($p['name']) ?></h2>
    <p class="muted small">Bu metin yapay zekayla hazırlandı. Teknik bilgileri kontrol edin, gerekirse düzeltin. Yalnızca işaretlediğiniz alanlar ürüne kaydedilir.</p>
    <form class="form" method="post" action="<?= e(url('/yonetim/yapay-zeka/urun/' . $p['id'] . '/kaydet')) ?>">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="use_seo_title" value="1" checked> SEO başlığı</label>
        <input name="seo_title" value="<?= e($d['seo_title']) ?>" maxlength="190">
        <label class="check"><input type="checkbox" name="use_seo_description" value="1" checked> SEO açıklaması</label>
        <textarea name="seo_description" rows="2" maxlength="320"><?= e($d['seo_description']) ?></textarea>
        <label class="check"><input type="checkbox" name="use_short_description" value="1" checked> Kısa açıklama</label>
        <textarea name="short_description" rows="3" maxlength="500"><?= e($d['short_description']) ?></textarea>
        <label class="check"><input type="checkbox" name="use_description" value="1" checked> Ürün açıklaması</label>
        <textarea name="description" rows="12"><?= e($d['description']) ?></textarea>
        <details><summary>Önizleme</summary><div class="content"><?= clean_html($d['description']) ?></div></details>
        <div class="form-actions"><button class="btn btn-primary">Seçilenleri ürüne kaydet</button> <a class="btn btn-ghost" href="<?= e(url('/yonetim/urunler/' . $p['id'])) ?>">Vazgeç</a></div>
    </form>
</section>
