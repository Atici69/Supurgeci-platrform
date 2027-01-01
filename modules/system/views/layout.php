<?php
/** @var string $title @var string $content @var array $menu @var array|null $user @var array $flash */
$current = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$basePath = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
$current = $basePath !== '' && str_starts_with($current, $basePath) ? substr($current, strlen($basePath)) ?: '/' : $current;
$icons = [
    'card' => 'M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 10h18M7 15h3',
    'home' => 'M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z',
    'box' => 'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
    'tag' => 'M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8zM7.5 7.5h.01',
    'folder' => 'M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
    'image' => 'M4 5h16v14H4zM4 15l4-4 5 5 3-3 4 4M15 9h.01',
    'cart' => 'M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L21 8H6M10 21h.01M18 21h.01',
    'users' => 'M16 20v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 20v-2a4 4 0 0 0-3-3.9M16 2.1a4 4 0 0 1 0 7.8',
    'puzzle' => 'M10 3h4v3a2 2 0 1 0 4 0V3h3v7h-3a2 2 0 1 0 0 4h3v7h-7v-3a2 2 0 1 0-4 0v3H3v-7h3a2 2 0 1 0 0-4H3V3h7z',
    'settings' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
    'plug' => 'M9 2v6M15 2v6M6 8h12v4a6 6 0 0 1-12 0zM12 18v4',
    'redirect' => 'M4 12h12M12 6l6 6-6 6M20 4v16',
    'activity' => 'M22 12h-4l-3 9L9 3l-3 9H2',
    'chat' => 'M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z',
    'bell' => 'M18 8a6 6 0 0 0-12 0c0 7-3 8-3 8h18s-3-1-3-8M13.7 21a2 2 0 0 1-3.4 0',
    'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18',
    'store' => 'M3 9l1.5-5h15L21 9M3 9h18M3 9v11h18V9M9 20v-6h6v6',
    'chart' => 'M3 3v18h18M7 15l4-4 3 3 6-6',
    'upload' => 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12',
    'percent' => 'M19 5 5 19M6.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM17.5 20a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
    'truck' => 'M1 3h15v13H1zM16 8h4l3 3v5h-7M5.5 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM18.5 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
    'file' => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6',
    'layout' => 'M3 3h18v18H3zM3 9h18M9 21V9',
    'dot' => 'M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
];
$icon = fn(string $n) => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($icons[$n] ?? $icons['dot']) . '"/></svg>';
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · <?= e(setting('site.name', 'Süpürgeci')) ?> Yönetim</title>
<link rel="stylesheet" href="<?= e(asset('modules/system/assets/admin.css')) ?>">
</head>
<body class="adm">
<aside class="adm-side" id="adm-side">
    <?php $logo = brand_logo(true); ?>
    <a class="adm-brand<?= $logo ? ' has-logo' : '' ?>" href="<?= e(url('/yonetim')) ?>">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="<?= e(setting('site.name', 'Süpürgeci')) ?>" class="adm-brand-img"><small>Yönetim paneli</small>
        <?php else: ?><span class="adm-logo">S</span><span><?= e(setting('site.name', 'Süpürgeci')) ?><small>Yönetim</small></span><?php endif; ?>
    </a>
    <nav class="adm-nav">
        <?php $groupIcons = ['Satış' => 'cart', 'Katalog' => 'box', 'Kampanyalar' => 'percent', 'Müşteri iletişimi' => 'chat', 'Büyüme' => 'chart', 'Entegrasyonlar' => 'plug', 'Vitrin' => 'layout', 'Sistem' => 'settings'];
        $isActive = fn(array $it) => $it['url'] === '/yonetim' ? $current === '/yonetim' : str_starts_with($current, $it['url']);
        foreach ($menu as $group => $items):
            $link = fn(array $it) => '<a href="' . e(url($it['url'])) . '" class="' . ($isActive($it) ? 'is-active' : '') . '">' . $icon($it['icon'] ?? 'dot') . '<span>' . e($it['label']) . '</span></a>';
            if ($group === ''): foreach ($items as $it) { echo $link($it); } continue; endif;
            $open = (bool) array_filter($items, $isActive); ?>
            <details class="adm-group" <?= $open ? 'open' : '' ?>>
                <summary><?= $icon($groupIcons[$group] ?? 'dot') ?><span><?= e($group) ?></span><em><?= count($items) ?></em></summary>
                <div class="adm-group-items"><?php foreach ($items as $it) { echo $link($it); } ?></div>
            </details>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="adm-main">
    <header class="adm-top">
        <button class="adm-burger" type="button" data-toggle="#adm-side" aria-label="Menü">☰</button>
        <h1><?= e($title) ?></h1>
        <form class="adm-search" method="get" action="<?= e(url('/yonetim/arama')) ?>" role="search" data-search-url="<?= e(url('/yonetim/arama')) ?>">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" placeholder="Ara: sayfa, ayar, ürün, sipariş…" aria-label="Panelde ara" autocomplete="off" spellcheck="false"
                role="combobox" aria-expanded="false" aria-controls="adm-search-list" aria-autocomplete="list">
            <kbd>Ctrl K</kbd>
            <div class="adm-search-pop" id="adm-search-list" role="listbox" hidden></div>
        </form>
        <div class="adm-top-right">
            <a class="btn btn-ghost" href="<?= e(url('/')) ?>" target="_blank" rel="noopener">Mağazayı aç ↗</a>
            <span class="adm-user"><?= e($user['name'] ?? '') ?></span>
            <form method="post" action="<?= e(url('/yonetim/cikis')) ?>"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Çıkış</button></form>
        </div>
    </header>
    <main class="adm-content">
        <?php foreach ($flash as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
</div>
<script src="<?= e(asset('modules/system/assets/admin.js')) ?>" defer></script>
</body>
</html>
