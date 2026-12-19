<?php
/**
 * "Robotunuza uygun parçayı bulun" çubuğu. Marka seçilince model listesi dolar; Parçaları göster → /yedek-parca/marka/model.
 * JavaScript yoksa yalnızca marka ile gönderilir, marka sayfasında modeller listelenir.
 * @var \Sp\Modules\Storefront\Storefront $store @var array|null $selected [markaSlug, modelSlug]
 */
require_once dirname(__DIR__) . '/icons.php';
$data = app()->container->get('compat')->selectorData();
if (!$data) {
    return;
}
[$selBrand, $selModel] = ($selected ?? null) ?: ['', ''];
$models = [];
foreach ($data as $b) {
    $models[$b['slug']] = $b['models'];
}
$wa = $store->whatsappLink('Merhaba, robotumun modelini bulamadım. Uygun parçayı bulmama yardım eder misiniz?');
?>
<form class="finder" method="get" action="<?= e(url('/parca-bul')) ?>" data-finder>
    <div class="finder-text">
        <h2>Robotunuza uygun parçayı bulun</h2>
        <p>Markanızı ve modelinizi seçin, uyumlu parçaları görün.</p>
        <?php if ($wa): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener">Modelinizi bilmiyor musunuz? WhatsApp'tan sorun →</a><?php endif; ?>
    </div>
    <label class="sr-only" for="finder-brand">Marka</label>
    <select id="finder-brand" name="marka" required>
        <option value="">1. Marka seçin</option>
        <?php foreach ($data as $b): ?><option value="<?= e($b['slug']) ?>" <?= $selBrand === $b['slug'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
    </select>
    <label class="sr-only" for="finder-model">Model</label>
    <select id="finder-model" name="model" <?= $selBrand === '' ? 'disabled' : '' ?>>
        <option value="">2. Model seçin</option>
        <?php foreach ($models[$selBrand] ?? [] as [$slug, $name]): ?><option value="<?= e($slug) ?>" <?= $selModel === $slug ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
    </select>
    <button class="btn finder-go" type="submit">Parçaları göster <?= ic('arrow', 18) ?></button>
    <script type="application/json" data-finder-models><?= json_encode($models, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</form>
