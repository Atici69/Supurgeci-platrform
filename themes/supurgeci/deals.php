<?php
/** Tüm saatlik fırsatlar (/firsatlar). @var array $deals @var string $heading @var \Sp\Modules\Storefront\Storefront $store */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => 'Süresi dolmadan kaçırma: geri sayımlı, sınırlı stoklu fırsat ürünleri.']);
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => $heading, 'url' => $canonical]]]) ?>
    <div class="section-head deals-head"><h1><?= e($heading) ?></h1><?php if ($deals): ?><p><?= count($deals) ?> ürün fırsatta. Süre bitince fiyat eski haline döner.</p><?php endif; ?></div>
    <?php if ($deals): ?>
        <div class="deal-list">
            <?php foreach ($deals as $d): ?><?= $this->insert('partials/deal-card', ['d' => $d, 'store' => $store, 'card' => true]) ?><?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="page-box empty-deals"><p>Şu an süren bir fırsat yok. Yeni fırsatlar kısa süre içinde burada olacak.</p>
            <a class="btn btn-primary" href="<?= e(url('/kampanyalar')) ?>">Kampanyalı ürünlere bak</a></div>
    <?php endif; ?>
</div>
