<?php
/** @var array $page */
require_once __DIR__ . '/icons.php';
$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical]);
$body = (string) $page['body'];
// Yasal metinlerde mağaza bilgileri ayarlardan gelir: {{unvan}}, {{adres}}, {{telefon}}, {{eposta}}, {{mersis}}, {{vergi}},
// {{site}}, {{kargo_ucreti}}, {{ucretsiz_kargo_siniri}}, {{kargoya_verme}}, {{iade_gun}}. Bilgi değişince metni tek tek düzeltmek gerekmez.
$fee = setting_float('store.shipping_fee');
$limit = setting_float('store.free_shipping_limit');
$tokens = [
    '{{unvan}}' => setting('site.company', setting('site.name')),
    '{{adres}}' => setting('site.address'),
    '{{telefon}}' => setting('site.phone'),
    '{{eposta}}' => setting('site.email'),
    '{{mersis}}' => setting('site.mersis'),
    '{{vergi}}' => setting('site.tax'),
    '{{site}}' => preg_replace('~^https?://~', '', url('/')),
    '{{kargo_ucreti}}' => $fee > 0 ? money($fee) : 'ücretsiz',
    '{{ucretsiz_kargo_siniri}}' => $limit > 0 ? number_format($limit, 0, ',', '.') . ' TL' : '',
    '{{kargoya_verme}}' => setting('store.dispatch_text'),
    '{{iade_gun}}' => (string) (int) setting_float('store.exchange_days', 14),
];
$body = strtr($body, array_map(fn($v) => e((string) $v), $tokens));
$hasBody = trim(strip_tags($body)) !== '';
$isContact = $page['slug'] === 'iletisim';
$wa = $store->whatsappLink('Merhaba, Süpürgeci sitesinden yazıyorum.');
?>
<div class="container">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => [['label' => $page['title'], 'url' => $canonical]]]) ?>
    <article class="page-box">
        <h1><?= e($page['title']) ?></h1>
        <div class="content">
            <?php if ($hasBody): ?><?= clean_html($body) ?><?php elseif (!$isContact): ?><p class="muted">Bu sayfanın içeriği hazırlanıyor. Sorunuz varsa <?= $wa ? '<a href="' . e($wa) . '" target="_blank" rel="noopener" style="color:var(--action)">WhatsApp hattımıza</a>' : 'bize' ?> yazabilirsiniz.</p><?php endif; ?>
            <?php if ($isContact): ?>
                <?php if (!$hasBody): ?><p>Sipariş, ürün uyumluluğu ya da robotunu satma konusunda bize aşağıdaki yollardan ulaşabilirsin.</p><?php endif; ?>
                <ul class="page-contact">
                    <?php if ($wa): ?><li><?= ic('wa', 20) ?> <a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp destek hattı</a></li><?php endif; ?>
                    <?php if ($v = setting('site.phone')): ?><li><?= ic('phone', 20) ?> <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $v)) ?>"><?= e($v) ?></a></li><?php endif; ?>
                    <?php if ($v = setting('site.email')): ?><li><?= ic('mail', 20) ?> <a href="mailto:<?= e($v) ?>"><?= e($v) ?></a></li><?php endif; ?>
                    <?php if ($v = setting('site.address')): ?><li><?= ic('pin', 20) ?> <span><?= nl2br(e($v)) ?></span></li><?php endif; ?>
                    <?php if ($v = setting('site.company')): ?><li><span class="muted"><?= e($v) ?><?= setting('site.mersis') ? ' · MERSİS: ' . e(setting('site.mersis')) : '' ?></span></li><?php endif; ?>
                </ul>
            <?php endif; ?>
        </div>
    </article>
</div>
