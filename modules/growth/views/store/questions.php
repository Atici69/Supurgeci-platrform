<?php /** @var array $p @var array $questions @var array|null $customer */ ?>
<div class="qa">
    <?php if (!$questions): ?><p class="muted">Bu ürünle ilgili sorunuz varsa yazın, en kısa sürede cevaplayalım. Robotunuzun marka ve modelini yazarsanız uyumu kontrol ederiz.</p><?php endif; ?>
    <?php foreach ($questions as $q): ?>
        <article class="qa-item">
            <p class="qa-q"><b>Soru:</b> <?= nl2br(e($q['question'])) ?> <span class="muted small">· <?= e(mb_substr((string) $q['name'], 0, 1)) ?>***</span></p>
            <p class="qa-a"><b>Süpürgeci:</b> <?= nl2br(e($q['answer'])) ?></p>
        </article>
    <?php endforeach; ?>
    <form class="rv-form" method="post" action="<?= e(url('/urun/' . $p['id'] . '/soru')) ?>">
        <?= csrf_field() ?>
        <h3>Satıcıya sor</h3>
        <?php if (!$customer): ?>
            <div class="grid-2"><label>Adınız<input name="name" maxlength="80" value="<?= e(old('name')) ?>"></label><label>E-posta (cevap buraya gelir)<input type="email" name="email" required value="<?= e(old('email')) ?>"></label></div>
        <?php endif; ?>
        <label>Sorunuz<textarea name="question" rows="3" minlength="10" maxlength="1000" required placeholder="ör. Roborock S7 MaxV ile uyumlu mu?"><?= e(old('question')) ?></textarea></label>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <button class="btn btn-primary">Gönder</button>
        <p class="muted small">Cevaplanan sorular, adınızın yalnızca ilk harfiyle ürün sayfasında görünebilir.</p>
    </form>
</div>
