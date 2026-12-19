<?php /** @var string $title @var array $rows @var \Sp\Modules\Storefront\Storefront $store */ ?>
<section class="section cart-extra">
    <div class="section-head"><h2><?= e($title) ?></h2></div>
    <div class="grid cols-4"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
</section>
