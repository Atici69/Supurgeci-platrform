<?php
/**
 * Parça asistanı sohbet kutusu. inline: sayfanın içinde açık (/parca-asistani), değilse sol altta açılır düğme.
 * JavaScript yoksa form /parca-asistani?q=... sayfasına gider ve cevap sunucuda hazırlanır.
 * @var bool $inline @var string $q @var array|null $answer AssistantController::answer() çıktısı
 */
$inline = !empty($inline);
$examples = ['Roborock S7 yan fırça', 'Dreame L10s filtre', 'Xiaomi S10 mop'];
?>
<link rel="stylesheet" href="<?= e(asset('modules/compat/assets/assistant.css')) ?>">
<div class="pa <?= $inline ? 'pa-inline' : '' ?>" data-pa data-endpoint="<?= e(url('/parca-asistani/sor')) ?>" data-cart="<?= e(url('/sepet/ekle')) ?>">
    <?php if (!$inline): ?>
        <div class="pa-backdrop" data-pa-close hidden></div>
        <button class="pa-fab" type="button" aria-expanded="false" aria-controls="pa-panel" aria-label="Parça asistanı" data-pa-open>
            <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M12 2a9 9 0 0 0-7.8 13.5L3 21l5.6-1.2A9 9 0 1 0 12 2Zm-3.5 8.5a1.3 1.3 0 1 1 0 2.6 1.3 1.3 0 0 1 0-2.6Zm3.5 0a1.3 1.3 0 1 1 0 2.6 1.3 1.3 0 0 1 0-2.6Zm3.5 0a1.3 1.3 0 1 1 0 2.6 1.3 1.3 0 0 1 0-2.6Z"/></svg>
            <span>Parça asistanı</span>
        </button>
    <?php endif; ?>
    <section class="pa-panel" id="pa-panel" <?= $inline ? '' : 'hidden role="dialog" aria-modal="false"' ?> aria-label="Parça asistanı">
        <header class="pa-head">
            <div><b>Parça asistanı</b><small>Robotunuzun modelini yazın, uyan parçaları gösterelim.</small></div>
            <?php if (!$inline): ?><button class="pa-x" type="button" aria-label="Asistanı kapat" data-pa-close><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg><span>Kapat</span></button><?php endif; ?>
        </header>
        <div class="pa-log" aria-live="polite" data-pa-log>
            <div class="pa-msg pa-bot">
                <p>Merhaba! Robot süpürgenizin markasını, modelini ve aradığınız parçayı yazın. Örneğin "Roborock S7 yan fırça".</p>
                <div class="pa-chips"><?php foreach ($examples as $ex): ?><a class="pa-chip" href="<?= e(url('/parca-asistani?q=' . rawurlencode($ex))) ?>" data-q="<?= e($ex) ?>"><?= e($ex) ?></a><?php endforeach; ?></div>
            </div>
            <?php if (!empty($answer)): ?>
                <div class="pa-msg pa-user"><p><?= e($q) ?></p></div>
                <div class="pa-msg pa-bot">
                    <p><?= e($answer['text']) ?></p>
                    <?php if ($answer['products']): ?>
                        <div class="pa-products">
                            <?php foreach ($answer['products'] as $p): ?>
                                <div class="pa-prod">
                                    <a class="pa-img" href="<?= e($p['url']) ?>"><?php if ($p['image']): ?><img src="<?= e($p['image']) ?>" alt="" loading="lazy" width="72" height="72"><?php endif; ?></a>
                                    <div class="pa-info">
                                        <a class="pa-name" href="<?= e($p['url']) ?>"><?= e($p['name']) ?></a>
                                        <span class="pa-price"><?php if ($p['old_price']): ?><s><?= e($p['old_price']) ?></s> <?php endif; ?><b><?= e($p['price']) ?></b></span>
                                        <?php if (!$p['in_stock']): ?><span class="pa-out">Tükendi</span>
                                        <?php elseif ($p['options']): ?><a class="pa-btn" href="<?= e($p['url']) ?>">Seçenekleri gör</a>
                                        <?php else: ?><form method="post" action="<?= e(url('/sepet/ekle')) ?>"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>"><button class="pa-btn" type="submit">Sepete ekle</button></form><?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($answer['more']): ?><a class="pa-more" href="<?= e($answer['more']['url']) ?>"><?= e($answer['more']['label']) ?> →</a><?php endif; ?>
                    <?php if ($answer['chips']): ?><div class="pa-chips"><?php foreach ($answer['chips'] as $c): ?><a class="pa-chip" href="<?= e(url('/parca-asistani?q=' . rawurlencode($c['q']))) ?>" data-q="<?= e($c['q']) ?>"><?= e($c['label']) ?></a><?php endforeach; ?></div><?php endif; ?>
                    <?php if ($answer['help'] && !$answer['products']): ?><a class="pa-help" href="<?= e($answer['help']) ?>" target="_blank" rel="noopener">Bulamadınız mı? WhatsApp'tan modelinizin fotoğrafını gönderin →</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <form class="pa-form" method="get" action="<?= e(url('/parca-asistani')) ?>" data-pa-form>
            <label class="sr-only" for="pa-q<?= $inline ? '-i' : '' ?>">Robotunuzun modeli ve aradığınız parça</label>
            <input id="pa-q<?= $inline ? '-i' : '' ?>" name="q" maxlength="200" autocomplete="off" placeholder="Ör. Roborock S7 yan fırça" value="" required>
            <button type="submit" aria-label="Gönder"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M3 20.5 21 12 3 3.5 3 10l12 2-12 2z"/></svg></button>
        </form>
        <p class="pa-note">Sonuçlar ürün adlarındaki model bilgisine göre listelenir. Emin olamazsanız sipariş öncesi bize yazın.</p>
    </section>
</div>
<script src="<?= e(asset('modules/compat/assets/assistant.js')) ?>" defer></script>
