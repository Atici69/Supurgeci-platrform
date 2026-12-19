<?php /** @var array $p @var bool $inStock @var array|null $customer */ $email = (string) ($customer['email'] ?? ''); ?>
<details class="alert-box" <?= $inStock ? '' : 'open' ?>>
    <summary><?= ic('bell', 16) ?> <?= $inStock ? 'Fiyatı düşünce haber ver' : 'Gelince haber ver' ?></summary>
    <form method="post" action="<?= e(url('/urun/' . $p['id'] . '/alarm')) ?>" class="alert-form">
        <?= csrf_field() ?><input type="hidden" name="type" value="<?= $inStock ? 'price' : 'stock' ?>">
        <input type="email" name="email" value="<?= e($email) ?>" placeholder="E-posta adresiniz" required>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <button class="btn btn-light">Haber ver</button>
    </form>
    <p class="muted small"><?= $inStock ? 'Fiyat düştüğünde bir kez e-posta gönderilir.' : 'Ürün stoğa girdiğinde bir kez e-posta gönderilir.' ?></p>
</details>
