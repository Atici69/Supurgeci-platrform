<?php $this->extend('layout', ['title' => $title, 'canonical' => $canonical]); ?>
<div class="container shop-page narrow">
    <h1>Sipariş takibi</h1>
    <?php if (!empty($payUnknown)): ?><p class="problem box">Ödeme sonucunu alamadık. Kartınızdan çekim yapıldıysa siparişiniz birkaç dakika içinde onaylanır; sipariş numaranızla buradan kontrol edebilirsiniz.</p><?php endif; ?>
    <p class="muted">Sipariş numaranızı ve siparişte kullandığınız e-posta adresini yazın.</p>
    <form class="box form-stack" method="post" action="<?= e(url('/siparis-takip')) ?>">
        <?= csrf_field() ?>
        <label>Sipariş numarası<input name="number" value="<?= e(old('number')) ?>" placeholder="ör. SPG100245" required></label>
        <label>E-posta<input type="email" name="email" value="<?= e(old('email')) ?>" required></label>
        <button class="btn btn-primary">Siparişimi göster</button>
    </form>
</div>
