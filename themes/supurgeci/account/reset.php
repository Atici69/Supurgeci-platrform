<?php $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page narrow">
    <form class="box form-stack" method="post" action="<?= e(url('/hesabim/sifre-yenile/' . $token)) ?>">
        <?= csrf_field() ?>
        <h1>Yeni şifre</h1>
        <label>Yeni şifre (en az 8 karakter)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label>Yeni şifre tekrar<input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></label>
        <button class="btn btn-primary btn-block">Şifremi değiştir</button>
    </form>
</div>
