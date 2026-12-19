<?php
/** @var array $page */
$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical]);
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => $page['title'], 'url' => $canonical]]]) ?>
    <article class="page-box">
        <h1><?= e($page['title']) ?></h1>
        <div class="content">
            <?= trim(strip_tags((string) $page['body'])) !== '' ? clean_html((string) $page['body']) : '<p class="muted">Bu sayfanın içeriği hazırlanıyor.</p>' ?>
        </div>
    </article>
</div>
