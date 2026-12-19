<?php $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page auth">
    <section class="box form-stack">
        <h1>Giriş yap</h1>
        <form method="post" action="<?= e(url('/hesabim/giris')) ?>" class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <label>E-posta<input type="email" name="email" value="<?= e(old('email')) ?>" required autocomplete="email"></label>
            <label>Şifre<input type="password" name="password" required autocomplete="current-password"></label>
            <button class="btn btn-primary btn-block">Giriş yap</button>
        </form>
        <p><a href="<?= e(url('/hesabim/sifremi-unuttum')) ?>">Şifremi unuttum</a></p>
    </section>
    <section class="box">
        <h2>Hesabınız yok mu?</h2>
        <p>Üye olunca siparişlerinizi tek yerden takip eder, adreslerinizi kaydeder, her siparişten Süpürgeci puanı kazanırsınız.</p>
        <a class="btn btn-light btn-block" href="<?= e(url('/hesabim/kayit')) ?>">Üye ol</a>
        <p class="muted small">Üye olmadan da alışveriş yapabilirsiniz. <a href="<?= e(url('/siparis-takip')) ?>">Sipariş takibi</a></p>
    </section>
</div>
