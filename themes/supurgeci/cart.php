<?php
/** @var array $items @var array $totals @var array|null $customer @var array|null $cartRow @var \Sp\Modules\Storefront\Storefront $store */
require_once __DIR__ . '/icons.php';
use Sp\Modules\Catalog\Catalog;
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
?>
<div class="container shop-page">
    <h1>Sepetim</h1>
    <?php if (!$items): ?>
        <div class="empty">
            <p><strong>Sepetiniz boş.</strong></p>
            <p>Robotunuza uygun parçayı bulmak için marka ve modelinizi seçebilirsiniz.</p>
            <a class="btn btn-primary" href="<?= e(url('/yedek-parca')) ?>">Parça bul</a> <a class="btn btn-light" href="<?= e(url('/urunler')) ?>">Tüm ürünler</a>
        </div>
    <?php else: ?>
        <?php if ($totals['free_left'] > 0): ?>
            <div class="ship-bar"><span><?= ic('truck', 18) ?> <strong><?= e(money($totals['free_left'])) ?></strong> daha ekleyin, kargo bedava olsun.</span>
                <i style="--p: <?= (int) min(100, round(($totals['free_limit'] - $totals['free_left']) / max(1, $totals['free_limit']) * 100)) ?>%"></i></div>
        <?php elseif ($totals['free_limit'] > 0): ?>
            <div class="ship-bar ok"><span><?= ic('truck', 18) ?> Kargonuz bedava.</span><i style="--p:100%"></i></div>
        <?php endif; ?>
        <div class="shop-grid">
            <form method="post" action="<?= e(url('/sepet/guncelle')) ?>" class="cart-list">
                <?= csrf_field() ?>
                <?php foreach ($items as $i): $p = $i['product']; ?>
                    <div class="cart-row <?= $i['problem'] ? 'has-problem' : '' ?>">
                        <a class="cart-img" href="<?= e($p ? Catalog::productUrl($p) : '#') ?>"><?php if ($i['image']): ?><img src="<?= e($store->img($i['image'], 'thumb')) ?>" alt="" width="88" height="88"><?php endif; ?></a>
                        <div class="cart-info">
                            <a href="<?= e($p ? Catalog::productUrl($p) : '#') ?>"><strong><?= e($i['name']) ?></strong></a>
                            <?php if ($i['variant_label']): ?><span class="muted small"><?= e($i['variant_label']) ?></span><?php endif; ?>
                            <?php foreach ((array) ($i['custom'] ?? []) as $cf): ?><span class="muted small"><?= e((string) ($cf['label'] ?? '')) ?>: <?= e((string) ($cf['value'] ?? '')) ?></span><?php endforeach; ?>
                            <?php if ($i['problem']): ?><span class="problem"><?= e($i['problem']) ?></span><?php endif; ?>
                            <span class="muted small">Birim: <?= e(money($i['price'])) ?></span>
                        </div>
                        <div class="qty"><button type="button" data-step="-" aria-label="Azalt">−</button><input name="qty[<?= (int) $i['id'] ?>]" value="<?= (int) $i['qty'] ?>" inputmode="numeric" aria-label="Adet"><button type="button" data-step="+" aria-label="Artır">+</button></div>
                        <div class="cart-line"><strong><?= e(money($i['line'])) ?></strong></div>
                        <button class="cart-del" type="submit" formaction="<?= e(url('/sepet/sil/' . $i['id'])) ?>" aria-label="Sepetten çıkar"><?= ic('close', 18) ?></button>
                    </div>
                <?php endforeach; ?>
                <div class="cart-actions"><button class="btn btn-light" type="submit">Sepeti güncelle</button><a class="btn btn-ghost" href="<?= e(url('/urunler')) ?>">Alışverişe devam et</a></div>
            </form>
            <aside class="summary">
                <h2>Sipariş özeti</h2>
                <?php foreach ((array) app()->events()->filter('storefront.cart_summary', [], ['totals' => $totals]) as $block): ?><?= $block ?><?php endforeach; ?>
                <?= $this->insert('partials/totals', ['totals' => $totals]) ?>
                <?= implode('', (array) app()->events()->filter('shop.cart.summary_extra', [], ['cart' => $cartRow, 'customer' => $customer])) ?>
                <?php if ($totals['has_problem']): ?><p class="problem">Satışta olmayan ya da stoğu yetmeyen ürünleri çıkarın.</p><?php endif; ?>
                <a class="btn btn-primary btn-lg btn-block <?= $totals['has_problem'] ? 'is-disabled' : '' ?>" href="<?= e(url('/odeme')) ?>">Siparişi tamamla <?= ic('arrow', 18) ?></a>
                <ul class="assure-list"><li><?= ic('swap', 16) ?> Uymazsa ücretsiz değişim</li><li><?= ic('lock', 16) ?> Güvenli ödeme</li><?php if ($wa = $store->whatsappLink('Merhaba, sepetimdeki ürünler hakkında sorum var.')): ?><li><?= ic('wa', 16) ?> <a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp'tan sor</a></li><?php endif; ?></ul>
            </aside>
        </div>
    <?php endif; ?>
    <?php foreach ((array) app()->events()->filter('storefront.cart_after', [], ['items' => $items, 'customer' => $customer]) as $block): ?><?= $block ?><?php endforeach; ?>
</div>
