<?php /** @var array $faqs */ ?>
<form class="form" method="post" action="<?= e(url('/yonetim/sayfalar/sss')) ?>">
    <?= csrf_field() ?>
    <p class="muted">Soruyu silmek için soru alanını boşaltıp kaydedin.</p>
    <?php foreach (array_merge($faqs, [['id' => 'new', 'grp' => 'Siparişler', 'question' => '', 'answer' => '', 'sort' => 99, 'active' => 1]]) as $f): ?>
        <section class="card">
            <?php if ($f['id'] === 'new'): ?><h2>Yeni soru</h2><?php endif; ?>
            <div class="grid-4">
                <label>Grup<input name="faqs[<?= e((string) $f['id']) ?>][grp]" value="<?= e($f['grp']) ?>"></label>
                <label style="grid-column:span 2">Soru<input name="faqs[<?= e((string) $f['id']) ?>][question]" value="<?= e($f['question']) ?>"></label>
                <label>Sıra<input name="faqs[<?= e((string) $f['id']) ?>][sort]" value="<?= (int) $f['sort'] ?>"></label>
            </div>
            <label>Cevap<textarea name="faqs[<?= e((string) $f['id']) ?>][answer]" rows="3"><?= e($f['answer']) ?></textarea></label>
            <label class="check"><input type="checkbox" name="faqs[<?= e((string) $f['id']) ?>][active]" value="1" <?= $f['active'] ? 'checked' : '' ?>> Yayında</label>
        </section>
    <?php endforeach; ?>
    <div class="form-actions sticky"><button class="btn btn-primary">Kaydet</button></div>
</form>
