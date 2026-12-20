<?php /** @var array|null $s @var array $positions @var \Sp\Modules\Media\MediaService $media */ ?>
<form class="card form" method="post" action="<?= e(url('/yonetim/vitrin/slider/kaydet')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($s['id'] ?? 0) ?>">
    <div class="grid-2">
        <label>Yer<select name="position"><?php foreach ($positions as $k => $l): ?><option value="<?= e($k) ?>" <?= ($s['position'] ?? 'hero') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Sıra<input name="sort" value="<?= (int) ($s['sort'] ?? 0) ?>"></label>
        <label>Başlık<input name="title" value="<?= e($s['title'] ?? '') ?>" maxlength="150" placeholder="ör. Roborock S8 serisinde kış fırsatı" required></label>
        <label>Alt başlık<input name="subtitle" value="<?= e($s['subtitle'] ?? '') ?>" maxlength="255"></label>
        <label>Düğme yazısı<input name="button_text" value="<?= e($s['button_text'] ?? '') ?>" maxlength="60" placeholder="ör. Hemen incele"></label>
        <label>Bağlantı (site içi)<input name="link" value="<?= e($s['link'] ?? '') ?>" placeholder="/kategori/robot-supurge"></label>
        <label>Yazı rengi<select name="theme"><option value="dark" <?= ($s['theme'] ?? 'dark') === 'dark' ? 'selected' : '' ?>>Beyaz yazı (koyu görsel)</option><option value="light" <?= ($s['theme'] ?? '') === 'light' ? 'selected' : '' ?>>Lacivert yazı (açık görsel)</option></select></label>
        <label class="check"><input type="checkbox" name="show_text" value="1" <?= ($s['show_text'] ?? 1) ? 'checked' : '' ?>> Başlık ve düğmeyi görselin üstüne yaz (görselde kendi yazısı varsa kapatın; başlık yine arama motorları ve ekran okuyucular için kullanılır)</label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= ($s['active'] ?? 1) ? 'checked' : '' ?>> Yayında</label>
        <label>Başlangıç<input type="datetime-local" name="starts_at" value="<?= !empty($s['starts_at']) ? e(date('Y-m-d\TH:i', strtotime((string) $s['starts_at']))) : '' ?>"></label>
        <label>Bitiş<input type="datetime-local" name="ends_at" value="<?= !empty($s['ends_at']) ? e(date('Y-m-d\TH:i', strtotime((string) $s['ends_at']))) : '' ?>"></label>
        <label>Masaüstü görseli (gerçek fotoğraf, 7:3 oran, ör. 1750×750)<input type="file" name="image" accept="image/jpeg,image/png,image/webp" <?= $s ? '' : 'required' ?>></label>
        <label>Mobil görseli (isteğe bağlı, kare 1080×1080)<input type="file" name="mobile_image" accept="image/jpeg,image/png,image/webp">
            <span class="muted small">Yüklemezseniz masaüstü görselinden telefon için kare bir sürüm kendiliğinden hazırlanır: görsel kırpılmaz, yazısı kesilmez, boşluk aynı görselin bulanık hâliyle dolar.</span></label>
        <?php if (!empty($s['mobile_image'])): ?>
            <div><span class="muted small"><?= !empty($s['mobile_auto']) ? 'Kendiliğinden hazırlanan mobil görsel' : 'Yüklediğiniz mobil görsel' ?></span><br>
                <img src="<?= e($media->url($s['mobile_image'], 'medium')) ?>" alt="" style="max-width:220px;border-radius:10px;border:1px solid var(--line)"></div>
            <?php if (empty($s['mobile_auto'])): ?><label class="check"><input type="checkbox" name="mobile_reset" value="1"> Yüklediğim mobil görseli bırak, masaüstü görselinden kendiliğinden hazırlansın</label><?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if (!empty($s['image'])): ?><img src="<?= e($media->url($s['image'], 'medium')) ?>" alt="" style="max-width:100%;border-radius:10px"><?php endif; ?>
    <div class="form-actions"><button class="btn btn-primary">Kaydet</button><a class="btn btn-ghost" href="<?= e(url('/yonetim/vitrin')) ?>">Vazgeç</a></div>
</form>
<?php if ($s): ?><form method="post" action="<?= e(url('/yonetim/vitrin/slider/' . $s['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="Slider silinsin mi?">Slider'ı sil</button></form><?php endif; ?>
