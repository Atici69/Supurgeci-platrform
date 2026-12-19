<?php /** @var array|null $p */ ?>
<form class="card form" method="post" action="<?= e(url('/yonetim/sayfalar/kaydet')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($p['id'] ?? 0) ?>">
    <div class="grid-2">
        <label>Başlık<input id="pg-title" name="title" value="<?= e($p['title'] ?? '') ?>" required></label>
        <label>Adres<input name="slug" value="<?= e($p['slug'] ?? '') ?>" data-slug-from="#pg-title"></label>
        <label>Alt bilgide göster<select name="footer_group">
            <?php foreach (['kurumsal' => 'Kurumsal sütunu', 'yardim' => 'Yardım sütunu', '' => 'Gösterme'] as $k => $l): ?><option value="<?= e($k) ?>" <?= ($p['footer_group'] ?? 'kurumsal') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Sıra<input name="sort" value="<?= (int) ($p['sort'] ?? 0) ?>"></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($p['active'] ?? 1) ? 'checked' : '' ?>> Yayında</label>
    </div>
    <label>İçerik (HTML: p, h2, h3, ul, li, strong, table)<textarea name="body" rows="18"><?= e($p['body'] ?? '') ?></textarea></label>
    <div class="grid-2">
        <label>SEO başlığı<input name="seo_title" value="<?= e($p['seo_title'] ?? '') ?>"></label>
        <label>SEO açıklaması<input name="seo_description" value="<?= e($p['seo_description'] ?? '') ?>"></label>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><a class="btn btn-ghost" href="<?= e(url('/yonetim/sayfalar')) ?>">Vazgeç</a></div>
</form>
