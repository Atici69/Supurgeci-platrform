<?php
/** @var int $page @var int $pages */
if (($pages ?? 1) <= 1) {
    return;
}
$q = $_GET;
$link = function (int $p) use ($q) {
    $q['sayfa'] = $p;
    return '?' . http_build_query($q);
};
?>
<nav class="pager" aria-label="Sayfalar">
    <?php if ($page > 1): ?><a href="<?= e($link($page - 1)) ?>">‹ Önceki</a><?php endif; ?>
    <span><?= (int) $page ?> / <?= (int) $pages ?></span>
    <?php if ($page < $pages): ?><a href="<?= e($link($page + 1)) ?>">Sonraki ›</a><?php endif; ?>
</nav>
