<?php $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page narrow">
    <form class="box form-stack" method="post" action="<?= e(url('/hesabim/kayit')) ?>">
        <?= csrf_field() ?>
        <h1>Üye ol</h1>
        <div class="grid-2"><label>Ad<input name="first_name" value="<?= e(old('first_name')) ?>" required autocomplete="given-name"></label><label>Soyad<input name="last_name" value="<?= e(old('last_name')) ?>" required autocomplete="family-name"></label></div>
        <label>E-posta<input type="email" name="email" value="<?= e(old('email')) ?>" required autocomplete="email"></label>
        <label>Cep telefonu (isteğe bağlı)<input type="tel" name="phone" value="<?= e(old('phone')) ?>" autocomplete="tel"></label>
        <div class="grid-2"><label>Şifre (en az 8 karakter)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label><label>Şifre tekrar<input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></label></div>
        <label class="check"><input type="checkbox" name="accept_kvkk" value="1" required> <span><a href="<?= e(url('/sayfa/gizlilik-ve-kvkk')) ?>" target="_blank" rel="noopener">Aydınlatma metnini</a> okudum.</span></label>
        <fieldset class="consents"><legend class="small">Kampanya ve fırsatlardan haberdar olmak istiyorum (isteğe bağlı):</legend>
            <label class="check"><input type="checkbox" name="consent_email" value="1" <?= old('consent_email') ? 'checked' : '' ?>> <span>E-posta ile</span></label>
            <label class="check"><input type="checkbox" name="consent_sms" value="1" <?= old('consent_sms') ? 'checked' : '' ?>> <span>SMS ile</span></label>
        </fieldset>
        <button class="btn btn-primary btn-block">Üye ol</button>
        <p class="muted small">Zaten üye misiniz? <a href="<?= e(url('/hesabim/giris')) ?>">Giriş yapın</a></p>
    </form>
</div>
