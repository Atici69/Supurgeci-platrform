<?php /** @var int $total @var int $withImg @var bool $enabled @var int $noGtin */ ?>
<section class="card" style="max-width:820px">
    <h2>Ürün feed'leri</h2>
    <?php if (!$enabled): ?><p class="text-danger">Feed'ler kapalı. Ayarlar › Ürün feed'leri bölümünden açabilirsiniz.</p><?php endif; ?>
    <p><?= (int) $withImg ?> ürün feed'de, <?= max(0, $total - $withImg) ?> ürün fotoğrafı olmadığı için dışarıda kalıyor<?= $total - $withImg > 0 ? ' (<a href="' . e(url('/yonetim/urunler/eksik-gorsel')) . '">listeyi gör</a>)' : '' ?>.
        <?php if ($noGtin): ?><?= (int) $noGtin ?> ürünün barkodu yok; Google bunları marka ve model koduyla tanır.<?php endif; ?></p>
    <table class="table"><thead><tr><th>Nerede kullanılır</th><th>Adres</th></tr></thead><tbody>
        <tr><td><b>Google Merchant Center</b><div class="muted small">Ürünlerin Google Alışveriş sekmesinde ücretsiz görünür. Merchant Center › Ürünler › Feed ekle › Zamanlanmış getirme.</div></td><td><code><?= e(url('/feed/google.xml')) ?></code></td></tr>
        <tr><td><b>TikTok ve Meta (Facebook, Instagram) kataloğu</b><div class="muted small">Google biçimini okurlar, aynı adres kullanılır.</div></td><td><code><?= e(url('/feed/google.xml')) ?></code></td></tr>
        <tr><td><b>Akakçe, Cimri ve fiyat karşılaştırma siteleri</b><div class="muted small">Mağaza başvurusunda XML adresi olarak verilir. Alan adlarını isterlerse sitenin yöneticisine bu adresi göstermeniz yeterli.</div></td><td><code><?= e(url('/feed/urunler.xml')) ?></code></td></tr>
    </tbody></table>
    <p class="muted small">Feed'ler saatte bir yenilenir. Fiyat ve stok değiştikçe bir sonraki yenilemede güncellenir.</p>
</section>
