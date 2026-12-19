<?php /** @var string $code */ ?>
<form class="coupon-form" method="post" action="<?= e(url('/sepet/kupon')) ?>">
    <?= csrf_field() ?>
    <?php if ($code !== ''): ?>
        <div class="coupon-on"><span><?= ic('tag', 16) ?> <strong><?= e($code) ?></strong> kuponu uygulandı</span><button class="link" name="remove" value="1">Kaldır</button></div>
    <?php else: ?>
        <label for="coupon-code" class="small">İndirim kuponu</label>
        <div class="coupon-row"><input id="coupon-code" name="code" maxlength="60" placeholder="Kupon kodu" autocomplete="off"><button class="btn btn-light">Uygula</button></div>
    <?php endif; ?>
</form>
