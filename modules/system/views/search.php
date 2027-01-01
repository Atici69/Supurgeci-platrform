<?php /** @var string $q @var array $groups @var int $min */ ?>
<form class="card adm-search-page" method="get" action="<?= e(url('/yonetim/arama')) ?>">
    <label>Panelde ara<input type="search" name="q" value="<?= e($q) ?>" placeholder="Sayfa, ayar, ürün, sipariş no, müşteri…" autofocus></label>
</form>
<?php if (mb_strlen($q) < $min): ?>
    <p class="muted">En az <?= (int) $min ?> harf yazın. Türkçe harf şart değil: "supurge" yazınca "Süpürge" de bulunur.</p>
<?php elseif (!$groups): ?>
    <p class="muted">"<?= e($q) ?>" için sonuç yok. Başka bir sözcük ya da stok kodu deneyin.</p>
<?php else: foreach ($groups as $g): ?>
    <section class="card">
        <h2><?= e($g['group']) ?></h2>
        <ul class="adm-search-list">
            <?php foreach ($g['items'] as $it): ?>
                <li><a href="<?= e($it['url']) ?>"><?= e($it['label']) ?></a> <span class="muted small"><?= e($it['hint']) ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endforeach; endif; ?>
