<?php $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page narrow">
    <form class="box form-stack" method="post" action="<?= e(url('/hesabim/sifremi-unuttum')) ?>">
        <?= csrf_field() ?>
        <h1>Şifremi unuttum</h1>
        <p class="muted">Hesabınızın e-posta adresini yazın, şifre yenileme bağlantısı gönderelim.</p>
        <label>E-posta<input type="email" name="email" required autocomplete="email"></label>
        <button class="btn btn-primary btn-block">Bağlantı gönder</button>
    </form>
</div>
