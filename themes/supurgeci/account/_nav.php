<?php /** @var string $active */ $links = ['/hesabim' => 'Siparişlerim', '/hesabim/adresler' => 'Adreslerim', '/favoriler' => 'Favorilerim', '/hesabim/bilgiler' => 'Bilgilerim']; ?>
<nav class="acc-nav">
    <?php foreach ($links as $u => $l): ?><a href="<?= e(url($u)) ?>" class="<?= $active === $u ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
    <form method="post" action="<?= e(url('/hesabim/cikis')) ?>"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Çıkış</button></form>
</nav>
