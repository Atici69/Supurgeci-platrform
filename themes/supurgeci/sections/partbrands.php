<?php
/** Ana sayfa: markaya göre yedek parça kartları (ilk 9). @var array $section @var \Sp\Modules\Storefront\Storefront $store */
if (!app()->container->has('compat')) {
    return;
}
$compat = app()->container->get('compat');
$all = $compat->brands();
if (!$all) {
    return;
}
$brands = array_map(function ($b) use ($compat) {
    $b['photos'] = $b['card_image'] ? [] : $compat->cardPhotos((int) $b['id']);
    $b['model_names'] = array_column(array_slice($compat->models((int) $b['id']), 0, 6), 'name');
    return $b;
}, array_slice($all, 0, 9));
?>
<section class="container section">
    <div class="section-head"><div><h2><?= e($section['title'] ?: 'Markaya göre yedek parça') ?></h2><p>Markanı seç, robotuna uyan fırça, filtre ve paspasları gör</p></div><a class="more" href="<?= e(url('/yedek-parca')) ?>">Tüm markalar (<?= count($all) ?>) →</a></div>
    <div class="brand-cards"><?php foreach ($brands as $b): ?><?= $this->insert('partials/brand-card', ['b' => $b, 'store' => $store]) ?><?php endforeach; ?></div>
</section>
