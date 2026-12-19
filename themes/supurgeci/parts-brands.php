<?php
/** Markaya göre yedek parça: tüm markaların resimli kartları. @var array $brands @var \Sp\Modules\Storefront\Storefront $store */
$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical]);
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => 'Yedek parça', 'url' => $canonical]]]) ?>
    <div class="finder-wrap" style="margin-top:0"><?= $this->insert('partials/partfinder', ['store' => $store]) ?></div>
    <div class="list-head" style="margin-top:28px"><div><h1>Markaya göre yedek parça</h1><span class="count"><?= count($brands) ?> marka</span></div></div>
    <?php if ($brands): ?>
        <div class="brand-cards"><?php foreach ($brands as $b): ?><?= $this->insert('partials/brand-card', ['b' => $b, 'store' => $store]) ?><?php endforeach; ?></div>
    <?php else: ?>
        <div class="empty">Markalar ve modeller ürünlerle birlikte eklenecek.</div>
    <?php endif; ?>
</div>
