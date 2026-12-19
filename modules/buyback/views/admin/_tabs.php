<?php /** @var string $active */ ?>
<div class="tabs" style="margin-bottom:14px;display:flex;gap:6px;flex-wrap:wrap">
    <?php foreach (['talepler' => ['Talepler', '/yonetim/robotunu-sat'], 'modeller' => ['Modeller ve sıfır fiyatları', '/yonetim/robotunu-sat/modeller'], 'ayarlar' => ['Fiyat politikası ve yükleme sınırları', '/yonetim/robotunu-sat/ayarlar']] as $k => [$l, $u]): ?>
        <a href="<?= e(url($u)) ?>" class="<?= $active === $k ? 'is-active' : '' ?>"><?= e($l) ?></a>
    <?php endforeach; ?>
</div>
