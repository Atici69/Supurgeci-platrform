<?php
/** @var \Sp\Modules\Storefront\Storefront $store */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => 'Süpürgeci\'de satılan robot süpürge ve dikey süpürge markaları.']);
$brands = $store->brands();
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => 'Markalar', 'url' => $canonical]]]) ?>
    <div class="list-head"><h1>Markalar</h1><span class="count"><?= count($brands) ?> marka</span></div>
    <div class="brand-strip">
        <?php foreach ($brands as $b): ?>
            <a href="<?= e(\Sp\Modules\Catalog\Catalog::brandUrl($b)) ?>"><?php if ($b['logo']): ?><img src="<?= e($store->img($b['logo'], 'thumb')) ?>" alt="<?= e($b['name']) ?>"><?php else: ?><?= e($b['name']) ?><?php endif; ?></a>
        <?php endforeach; ?>
    </div>
    <?php if (!$brands): ?><div class="empty">Markalar ürünlerle birlikte eklenecek.</div><?php endif; ?>
</div>
