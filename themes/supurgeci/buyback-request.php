<?php
/** Müşterinin talep sayfası (gizli bağlantı). @var array $r @var array $policy @var array $files */
use Sp\Modules\Buyback\Buyback;
$this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]);
$opts = array_map(fn($o) => $policy['options'][$o]['label'] ?? $o, (array) json_decode((string) $r['options'], true));
$flow = ['new', 'offered', 'accepted', 'received', 'inspected', 'paid'];
$pos = array_search($r['status'], $flow, true);
?>
<div class="container shop-page narrow bb-page">
    <h1>Robot alım talebiniz</h1>
    <p class="muted">Bu sayfanın bağlantısını saklayın, talebinizin durumunu buradan izleyebilirsiniz.</p>
    <?php if ($pos !== false): ?>
        <ol class="bb-flow"><?php foreach ($flow as $i => $s): ?><li class="<?= $i < $pos ? 'is-done' : ($i === $pos ? 'is-now' : '') ?>"><?= e(Buyback::STATUSES[$s]) ?></li><?php endforeach; ?></ol>
    <?php else: ?>
        <p class="box"><b><?= e(Buyback::STATUSES[$r['status']] ?? $r['status']) ?></b></p>
    <?php endif; ?>
    <section class="box">
        <h2><?= e($r['brand_text'] . ' ' . $r['model_text']) ?></h2>
        <p>Durum: <?= e($policy['conditions'][$r['condition_code']]['label'] ?? (\Sp\Modules\Buyback\Buyback::LEGACY_CONDITIONS[$r['condition_code']] ?? $r['condition_code'])) ?><?= $opts ? ' · ' . e(implode(', ', $opts)) : '' ?></p>
        <?php if ($files): ?><p class="muted small"><?= count($files) ?> dosya eklendi.</p><?php endif; ?>
        <?php if ($r['status'] === 'inspected' && (float) $r['final_price'] > 0): ?>
            <p class="bb-range">Net teklifimiz: <?= e(money((float) $r['final_price'])) ?></p>
            <p class="muted small">Robotunuz incelendi ve bu fiyatı belirledik. Kabul ederseniz ödemenizi yaparız, kabul etmezseniz robotunuzu size geri göndeririz.</p>
        <?php elseif ((float) $r['offer_max'] > 0 && !in_array($r['status'], ['paid', 'rejected', 'cancelled'], true)): ?>
            <p class="bb-range">Tahmini teklif: <?= e(money((float) $r['offer_min'])) ?> - <?= e(money((float) $r['offer_max'])) ?></p>
            <p class="bb-disclaimer">Bu fiyat tahminidir ve bağlayıcı değildir. Net teklif, robotunuz bize ulaşıp incelendikten sonra verilir.</p>
        <?php elseif ($r['status'] === 'new'): ?>
            <p class="muted">Bu model için teklifi ekibimiz belirleyip size iletecek.</p>
        <?php endif; ?>
        <?php if ($r['status'] === 'paid' && (float) $r['final_price'] > 0): ?><p>Ödenen tutar: <b><?= e(money((float) $r['final_price'])) ?></b>. Teşekkür ederiz.</p><?php endif; ?>
        <?php if (in_array($r['status'], ['offered', 'inspected'], true)): ?>
            <form method="post" action="<?= e(url('/robotunu-sat/talep/' . $r['token'])) ?>" class="bb-answer">
                <?= csrf_field() ?>
                <button class="btn btn-primary" name="answer" value="accept"><?= $r['status'] === 'inspected' ? 'Net teklifi kabul ediyorum' : 'Robotumu göndermek istiyorum' ?></button>
                <button class="btn btn-light" name="answer" value="decline" data-confirm="Talebinizi iptal etmek istediğinize emin misiniz?">Vazgeçtim</button>
            </form>
            <?php if ($r['status'] === 'offered'): ?><p class="muted small">Kabul ederseniz gönderim için size ulaşacağız. Bu adım bir satış sözleşmesi değildir; net fiyatı inceleme sonrası onayınıza sunarız.</p><?php endif; ?>
        <?php endif; ?>
    </section>
    <p class="muted small">Sorunuz mu var? <?php if (whatsapp_number(setting('site.whatsapp'))): ?><a href="https://wa.me/<?= e(whatsapp_number(setting('site.whatsapp'))) ?>" target="_blank" rel="noopener">WhatsApp'tan yazın</a>, talep numaranız <b>#<?= (int) $r['id'] ?></b>.<?php else: ?>Talep numaranız <b>#<?= (int) $r['id'] ?></b>.<?php endif; ?></p>
</div>
