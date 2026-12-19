<?php
/** @var int $status @var string $title @var string $message */
$this->extend('layout', ['title' => $title, 'noindex' => true]);
?>
<div class="container">
    <div class="page-box" style="text-align:center;margin-top:40px">
        <p style="font-size:64px;font-weight:700;color:var(--blue);margin:0;line-height:1"><?= (int) $status ?></p>
        <h1><?= e($title) ?></h1>
        <p class="muted"><?= e($message ?: ($status === 404 ? 'Aradığın sayfa taşınmış ya da kaldırılmış olabilir.' : 'Lütfen biraz sonra tekrar dene.')) ?></p>
        <form class="search" action="<?= e(url('/ara')) ?>" method="get" style="margin:22px auto;max-width:520px">
            <input name="q" placeholder="Ürün ya da model ara" aria-label="Ürün ara"><button type="submit" aria-label="Ara">⌕</button>
        </form>
        <a class="btn btn-primary" href="<?= e(url('/')) ?>">Ana sayfaya dön</a>
    </div>
</div>
