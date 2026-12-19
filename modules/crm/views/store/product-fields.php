<?php /** Sepete ekle formunun içinde. @var array $fields */ ?>
<div class="pfields">
    <?php foreach ($fields as $f): ?>
        <?php if ($f['type'] === 'file'): ?>
            <label><?= e($f['label']) ?><?= $f['required'] ? ' *' : '' ?><input type="file" name="pf<?= (int) $f['id'] ?>" accept=".jpg,.jpeg,.png,.pdf" <?= $f['required'] ? 'required' : '' ?>></label>
        <?php else: ?>
            <label><?= e($f['label']) ?><?= $f['required'] ? ' *' : '' ?><input name="pf[<?= (int) $f['id'] ?>]" maxlength="<?= (int) $f['max_length'] ?>" <?= $f['required'] ? 'required' : '' ?>></label>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
