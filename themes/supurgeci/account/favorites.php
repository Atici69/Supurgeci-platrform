<?php /** @var array $rows @var \Sp\Modules\Storefront\Storefront $store */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <h1>Favorilerim</h1>
    <?= $this->insert('account/_nav', ['active' => '/favoriler']) ?>
    <?php if ($rows): ?><div class="grid cols-4"><?php foreach ($rows as $p): ?><?= $this->insert('partials/product-card', ['p' => $p, 'store' => $store]) ?><?php endforeach; ?></div>
    <?php else: ?><div class="empty"><p>Favori ürününüz yok. Ürün sayfalarındaki kalp simgesiyle ekleyebilirsiniz.</p></div><?php endif; ?>
</div>
