<?php
/** @var array $section */
require_once dirname(__DIR__) . '/icons.php';
?>
<section class="container section">
    <div class="secondhand">
        <div class="sh-text">
            <span class="eyebrow">İkinci el alım satım</span>
            <h2>Robotunu sat, yenisine geç</h2>
            <p>Kullanmadığın robot süpürgenin modelini ve durumunu yaz, sana teklif verelim. Kabul edersen kargoyla gönder, ödemen hesabına geçsin. Ya da kontrol edilmiş ikinci el robotlara göz at.</p>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <a class="btn btn-primary btn-lg" href="<?= e(url('/robotunu-sat')) ?>">Teklif al <?= ic('arrow', 18) ?></a>
                <a class="btn btn-light btn-lg" href="<?= e(url('/ikinci-el')) ?>">İkinci el robotlar</a>
            </div>
        </div>
        <div class="sh-steps">
            <div><b>1</b><strong>Modelini yaz</strong><span>Marka, model ve durumunu formdan bildir</span></div>
            <div><b>2</b><strong>Teklifini al</strong><span>Fiyat teklifini sana iletelim</span></div>
            <div><b>3</b><strong>Gönder, ödemeni al</strong><span>Onaylarsan kargola, ödeme hesabına</span></div>
        </div>
    </div>
</section>
