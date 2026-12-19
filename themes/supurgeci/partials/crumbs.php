<?php
/** @var array $breadcrumbs [{label, url}] */
$items = array_merge([['label' => 'Ana sayfa', 'url' => url('/')]], $breadcrumbs ?? []);
$ld = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => []];
foreach ($items as $i => $b) {
    $ld['itemListElement'][] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $b['label'], 'item' => $b['url']];
}
?>
<nav class="crumbs" aria-label="Konum">
    <?php foreach ($items as $i => $b): ?>
        <?php if ($i === count($items) - 1): ?><span aria-current="page"><?= e($b['label']) ?></span>
        <?php elseif ($i === 0): ?><a href="<?= e($b['url']) ?>"><?= e($b['label']) ?></a>
        <?php else: ?><span><a href="<?= e($b['url']) ?>"><?= e($b['label']) ?></a></span><?php endif; ?>
    <?php endforeach; ?>
</nav>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
