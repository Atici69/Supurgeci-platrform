<?php /** @var array $rows @var int $every @var int $keep */ ?>
<div class="layout-2">
    <section class="card">
        <div class="card-head"><h2>Veritabanı yedekleri</h2>
            <form method="post" action="<?= e(url('/yonetim/yedekler')) ?>"><?= csrf_field() ?><button class="btn btn-primary">Şimdi yedek al</button></form></div>
        <table class="table">
            <thead><tr><th>Tarih</th><th>Boyut</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $b): ?>
                <tr>
                    <td><?= e(date('d.m.Y H:i', $b['time'])) ?></td>
                    <td><?= e(number_format($b['size'] / 1048576, 2, ',', '.')) ?> MB</td>
                    <td class="right"><a class="btn btn-small" href="<?= e(url('/yonetim/yedekler/indir/' . $b['name'])) ?>">İndir</a>
                        <form method="post" action="<?= e(url('/yonetim/yedekler/sil/' . $b['name'])) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Bu yedek silinsin mi?">Sil</button></form></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="3" class="muted">Henüz yedek yok.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </section>
    <aside>
        <section class="card">
            <h2>Otomatik yedek</h2>
            <form class="form" method="post" action="<?= e(url('/yonetim/yedekler/ayarlar')) ?>">
                <?= csrf_field() ?>
                <label>Kaç saatte bir (0: kapalı)<input type="number" name="every_hours" min="0" max="168" value="<?= (int) $every ?>"></label>
                <label>Saklanacak yedek sayısı<input type="number" name="keep" min="1" max="90" value="<?= (int) $keep ?>"></label>
                <button class="btn btn-primary btn-block">Kaydet</button>
            </form>
            <p class="help" style="margin-top:12px">Bu yedek ürünleri, siparişleri, müşterileri ve ayarları içerir. Ürün görselleri ve yüklenen dosyalar için hosting panelinin (cPanel) tam yedeğini de düzenli alın.
                Yedekler sunucuda web'den erişilemeyen bir klasörde durur; arada bir indirip başka bir yerde saklamanızı öneririz.</p>
        </section>
    </aside>
</div>
