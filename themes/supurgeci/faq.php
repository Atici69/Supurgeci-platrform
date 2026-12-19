<?php
/** @var \Sp\Modules\Storefront\Storefront $store */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => 'Sipariş, kargo, değişim ve ürünlerle ilgili sık sorulan sorular.']);
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => 'Sık sorulan sorular', 'url' => $canonical]]]) ?>
    <div class="page-box" style="max-width:980px">
        <h1>Sık sorulan sorular</h1>
        <div class="faq" style="grid-template-columns:1fr">
            <?php foreach ($store->faqs() as $grp => $items): ?>
                <div><h3 style="margin-top:12px"><?= e($grp) ?></h3>
                    <?php foreach ($items as $f): ?><details><summary><?= e($f['question']) ?></summary><div><?= clean_html((string) $f['answer']) ?></div></details><?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
