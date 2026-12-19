<?php /** @var array $rows @var string $status */ ?>
<div class="tabs">
    <?php foreach (['new' => 'Cevap bekleyen', 'answered' => 'Cevaplanan', 'hidden' => 'Gizlenen'] as $k => $l): ?><a href="<?= e(url('/yonetim/sorular?durum=' . $k)) ?>" class="<?= $status === $k ? 'is-on' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>
<?php foreach ($rows as $q): ?>
    <section class="card">
        <div class="card-head"><h2><a href="<?= e(url('/urun/' . $q['slug'])) ?>" target="_blank" rel="noopener"><?= e($q['product_name']) ?></a></h2><span class="muted small"><?= e(date('d.m.Y H:i', strtotime((string) $q['created_at']))) ?></span></div>
        <p><?= nl2br(e($q['question'])) ?></p>
        <p class="muted small"><?= e($q['name']) ?> · <?= e($q['email']) ?></p>
        <form class="form" method="post" action="<?= e(url('/yonetim/sorular/' . $q['id'])) ?>">
            <?= csrf_field() ?>
            <label>Cevap<textarea name="answer" rows="3"><?= e($q['answer']) ?></textarea></label>
            <label class="check"><input type="checkbox" name="public" value="1" <?= $q['public'] ? 'checked' : '' ?>> Ürün sayfasında göster</label>
            <label class="check"><input type="checkbox" name="notify" value="1" <?= $q['answer'] === '' ? 'checked' : '' ?>> Cevabı müşteriye e-postayla gönder</label>
            <div class="form-actions"><button class="btn btn-primary">Kaydet</button> <button class="btn btn-ghost" name="hide" value="1">Gizle</button></div>
        </form>
    </section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card"><p class="muted">Bu listede soru yok.</p></section><?php endif; ?>
