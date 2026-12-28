<?php
/** Parça asistanı sayfası. @var string $title @var string $canonical @var string $description @var string $q @var array|null $answer */
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'description' => $description, 'noindex' => $noindex ?? false]);
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => 'Parça asistanı', 'url' => $canonical]]]) ?>
    <div class="page-box pa-page">
        <h1>Robotunuza uyan parçayı bulun</h1>
        <p class="muted">Markayı, modeli ve aradığınız parçayı yazın; uyumlu ürünleri fiyat ve stoğuyla gösterelim.</p>
        <?= app()->view()->render('compat::store/assistant', ['inline' => true, 'q' => $q, 'answer' => $answer]) ?>
    </div>
</div>
