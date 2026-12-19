<?php /** @var array $customer */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <h1>Bilgilerim</h1>
    <?= $this->insert('account/_nav', ['active' => '/hesabim/bilgiler']) ?>
    <form class="box form-stack" method="post" action="<?= e(url('/hesabim/bilgiler')) ?>" style="max-width:620px">
        <?= csrf_field() ?>
        <p class="muted">E-posta: <?= e($customer['email']) ?></p>
        <div class="grid-2"><label>Ad<input name="first_name" value="<?= e($customer['first_name']) ?>" required></label><label>Soyad<input name="last_name" value="<?= e($customer['last_name']) ?>" required></label></div>
        <label>Telefon<input type="tel" name="phone" value="<?= e($customer['phone']) ?>"></label>
        <?= implode('', (array) app()->events()->filter('shop.profile_fields', [], ['customer' => $customer])) ?>
        <?php $cs = app()->container->has('consents') ? app()->container->get('consents') : null;
        $emailOn = $cs ? $cs->allowed('email', (string) $customer['email']) : (bool) $customer['marketing_consent'];
        $smsOn = $cs ? $cs->allowed('sms', (string) $customer['phone']) : (bool) $customer['marketing_consent']; ?>
        <fieldset class="consents"><legend class="small">Kampanya ve fırsatlardan haberdar olmak istiyorum:</legend>
            <label class="check"><input type="checkbox" name="consent_email" value="1" <?= $emailOn ? 'checked' : '' ?>> <span>E-posta ile</span></label>
            <label class="check"><input type="checkbox" name="consent_sms" value="1" <?= $smsOn ? 'checked' : '' ?>> <span>SMS ile (yukarıdaki telefon numarasına)</span></label>
        </fieldset>
        <h2>Şifre değiştir</h2>
        <div class="grid-2"><label>Mevcut şifre<input type="password" name="current_password" autocomplete="current-password"></label><label>Yeni şifre<input type="password" name="new_password" minlength="8" autocomplete="new-password"></label></div>
        <button class="btn btn-primary">Kaydet</button>
    </form>
</div>
