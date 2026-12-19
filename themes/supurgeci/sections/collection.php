<?php
/** Koleksiyon vitrini. Ayarda {"slug":"koleksiyon-adresi","limit":8}. @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$slug = (string) ($section['config']['slug'] ?? '');
$db = app()->db();
if ($slug === '' || !$db->tableExists('collections') || !($c = $db->first('SELECT * FROM collections WHERE slug = ? AND active = 1', [$slug]))) {
    return;
}
$ids = array_map('intval', array_column($db->all('SELECT product_id FROM collection_products WHERE collection_id = ? ORDER BY sort, id LIMIT 40', [$c['id']]), 'product_id'));
$rows = $ids ? $store->catalog()->query(['ids' => $ids], 1, 40)['rows'] : [];
usort($rows, fn($a, $b) => array_search((int) $a['id'], $ids, true) <=> array_search((int) $b['id'], $ids, true));
$rows = array_slice($rows, 0, max(1, (int) ($section['config']['limit'] ?? 8)));
if (!$rows) {
    return;
}
?>
<section class="container section">
    <div class="section-head"><h2><?= e($section['title'] ?: $c['name']) ?></h2><a class="more" href="<?= e(url('/koleksiyon/' . $c['slug'])) ?>">Tümünü gör →</a></div>
    <div class="grid cols-4"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
</section>
