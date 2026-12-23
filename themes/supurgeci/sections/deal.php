<?php
/** Saatlik fırsat ürünleri: geri sayım, kalan adet, "Tümünü gör" ve sağ-sol oklu kayan şerit. @var array $section @var \Sp\Modules\Storefront\Storefront $store */
if (!app()->container->has('deals')) {
    return;
}
$dealSvc = app()->container->get('deals');
$deals = $dealSvc->showcase(method_exists($dealSvc, 'showcaseLimit') ? $dealSvc->showcaseLimit((int) ($section['config']['limit'] ?? 2)) : (int) ($section['config']['limit'] ?? 2));
if (!$deals) {
    return;
}
$marquee = count($deals) >= 3;   // 3 ve üstü fırsat: oklu, kendiliğinden sağa kayan şerit (dokununca / üstüne gelince durur)
$chev = fn(string $d) => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
?>
<section class="container section deal-sec">
    <div class="section-head"><h2><?= e($section['title'] ?: '2 Saatlik Fırsat') ?></h2><a class="more" href="<?= e(url('/firsatlar')) ?>">Tümünü gör →</a></div>
    <?php if ($marquee): ?>
        <div class="deal-carousel" data-deal-carousel>
            <button type="button" class="deal-nav prev" data-dir="-1" aria-label="Önceki fırsatlar"><?= $chev('M15 5l-7 7 7 7') ?></button>
            <div class="deal-marquee" tabindex="-1"><div class="deal-track">
                <?php foreach ($deals as $d): ?><?= $this->insert('partials/deal-card', ['d' => $d, 'store' => $store, 'card' => true]) ?><?php endforeach; ?>
            </div></div>
            <button type="button" class="deal-nav next" data-dir="1" aria-label="Sonraki fırsatlar"><?= $chev('M9 5l7 7-7 7') ?></button>
        </div>
    <?php else: ?>
        <div class="deal-grid deal-n<?= count($deals) ?>">
            <?php foreach ($deals as $d): ?><?= $this->insert('partials/deal-card', ['d' => $d, 'store' => $store]) ?><?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
