<?php /** @var array $section */ ?>
<section class="container section">
    <div class="newsletter">
        <div><h2>Kampanyaları kaçırma</h2><p>Yeni ürünler, indirimler ve robot bakım ipuçları e-postana gelsin.</p></div>
        <form method="post" action="<?= e(url('/bulten')) ?>">
            <?= csrf_field() ?>
            <input type="email" name="email" placeholder="E-posta adresin" required aria-label="E-posta adresin">
            <button class="btn btn-navy btn-lg" type="submit">Abone ol</button>
            <label><input type="checkbox" name="consent" value="1" required> Kampanya ve bilgilendirme e-postaları almayı kabul ediyorum. <a href="<?= e(url('/sayfa/gizlilik-ve-kvkk')) ?>" style="text-decoration:underline">Aydınlatma metni</a></label>
        </form>
    </div>
</section>
