<?php /** @var array $p @var bool $configured — ürün formunun içinde gösterilir, kendi formu yoktur */ ?>
<section class="card">
    <h2>Yapay zekayla metin</h2>
    <?php if (!$configured): ?>
        <p class="muted small">Ürün açıklamasını ve SEO alanlarını yapay zekaya yazdırmak için önce <a href="<?= e(url('/yonetim/yapay-zeka')) ?>">anahtarı ekleyin</a>.</p>
    <?php else: ?>
        <p class="muted small">Ürünün adı, markası, teknik özellikleri ve uyumlu modellerinden açıklama, kısa açıklama ve SEO başlığı taslağı hazırlanır. Ürüne yalnızca siz onaylarsanız kaydedilir. Her istek ücretlidir.
            Bu sayfada kaydetmediğiniz değişiklik varsa önce kaydedin.</p>
        <label>Not (isteğe bağlı)<input name="ai_note" maxlength="500" placeholder="ör. evcil hayvan sahiplerine vurgu yap"></label>
        <button class="btn btn-light" type="submit" formaction="<?= e(url('/yonetim/yapay-zeka/urun/' . $p['id'])) ?>" formenctype="application/x-www-form-urlencoded">Taslak oluştur</button>
    <?php endif; ?>
</section>
