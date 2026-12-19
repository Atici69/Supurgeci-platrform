<?php /** @var array $p @var array $reviews @var array|null $customer */
$stars = fn(float $n) => str_repeat('★', (int) round($n)) . str_repeat('☆', 5 - (int) round($n)); ?>
<div class="reviews">
    <?php if ((int) $p['review_count'] > 0): ?>
        <p class="rv-sum"><span class="stars" aria-label="5 üzerinden <?= e(number_format((float) $p['rating'], 1, ',', '')) ?>"><?= $stars((float) $p['rating']) ?></span>
            <strong><?= e(number_format((float) $p['rating'], 1, ',', '')) ?></strong> · <?= (int) $p['review_count'] ?> değerlendirme</p>
    <?php else: ?><p class="muted">Bu ürün için henüz değerlendirme yok. İlk yorumu siz yazın.</p><?php endif; ?>
    <?php foreach ($reviews as $rv): ?>
        <article class="rv">
            <div class="rv-head"><span class="stars"><?= $stars((float) $rv['rating']) ?></span> <strong><?= e($rv['title']) ?></strong></div>
            <p><?= nl2br(e($rv['body'])) ?></p>
            <p class="muted small"><?= e(mb_substr($rv['name'], 0, 1) . str_repeat('*', max(2, mb_strlen($rv['name']) - 1))) ?> · <?= e(date('d.m.Y', strtotime((string) $rv['created_at']))) ?><?= $rv['verified'] ? ' · <span class="verified">✓ Bu ürünü satın aldı</span>' : '' ?></p>
            <?php if ($rv['reply'] !== ''): ?><div class="rv-reply"><strong>Süpürgeci:</strong> <?= nl2br(e($rv['reply'])) ?></div><?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if ($customer || setting('marketing.reviews_guest', '0') === '1'): ?>
        <form class="rv-form" method="post" action="<?= e(url('/urun/' . $p['id'] . '/yorum')) ?>">
            <?= csrf_field() ?>
            <h3>Değerlendirme yaz</h3>
            <fieldset class="rv-rate"><legend>Puanınız</legend>
                <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="rv<?= $i ?>" name="rating" value="<?= $i ?>" <?= $i === 5 ? 'required' : '' ?>><label for="rv<?= $i ?>" title="<?= $i ?> yıldız">★</label><?php endfor; ?>
            </fieldset>
            <?php if (!$customer): ?><label>Adınız<input name="name" maxlength="120" required></label><?php endif; ?>
            <label>Başlık<input name="title" maxlength="150"></label>
            <label>Yorumunuz<textarea name="body" rows="4" minlength="10" maxlength="3000" required></textarea></label>
            <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
            <button class="btn btn-primary">Gönder</button>
            <p class="muted small">Yorumlar kontrol edildikten sonra yayınlanır. Adınızın yalnızca ilk harfi görünür.</p>
        </form>
    <?php else: ?>
        <p><a href="<?= e(url('/hesabim/giris')) ?>" style="color:var(--action);font-weight:600">Giriş yapın</a>, ürünü değerlendirin.</p>
    <?php endif; ?>
</div>
