<?php /** @var array $sections @var \Sp\Core\Support\Settings $settings */ ?>
<form class="form" method="post" action="<?= e(url('/yonetim/ayarlar')) ?>">
    <?= csrf_field() ?>
    <?php foreach ($sections as $s): ?>
        <section class="card">
            <h2><?= e($s['title']) ?></h2>
            <?php if (!empty($s['help'])): ?><p class="help"><?= e($s['help']) ?></p><?php endif; ?>
            <div class="grid-2">
            <?php foreach ($s['fields'] as $f):
                $name = str_replace('.', '__', $f['key']);
                $type = $f['type'] ?? 'text';
                $val = $type === 'secret' ? '' : $settings->get($f['key']);
                $anchor = e(\Sp\Modules\System\AdminSearch::settingAnchor((string) $f['key'])); ?>
                <?php if ($type === 'bool'): ?>
                    <label class="check span-2" id="<?= $anchor ?>"><input type="checkbox" name="<?= e($name) ?>" value="1" <?= $val === '1' ? 'checked' : '' ?>> <?= e($f['label']) ?></label>
                <?php elseif ($type === 'textarea'): ?>
                    <label class="span-2" id="<?= $anchor ?>"><?= e($f['label']) ?><textarea name="<?= e($name) ?>" rows="3"><?= e($val) ?></textarea></label>
                <?php elseif ($type === 'select'): ?>
                    <label id="<?= $anchor ?>"><?= e($f['label']) ?><select name="<?= e($name) ?>">
                        <?php foreach ($f['options'] as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) $k === $val ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select></label>
                <?php elseif ($type === 'secret'): ?>
                    <label id="<?= $anchor ?>"><?= e($f['label']) ?><input type="password" name="<?= e($name) ?>" autocomplete="new-password"
                        placeholder="<?= $settings->get($f['key']) !== '' ? 'Kayıtlı (değiştirmek için yazın)' : 'Girilmedi' ?>"></label>
                <?php else: ?>
                    <label id="<?= $anchor ?>"><?= e($f['label']) ?><input type="<?= $type === 'number' ? 'text' : ($type === 'color' ? 'color' : 'text') ?>" name="<?= e($name) ?>" value="<?= e($val ?: ($type === 'color' ? '#0b5fff' : '')) ?>"></label>
                <?php endif; ?>
                <?php if (!empty($f['help'])): ?><p class="help span-2"><?= e($f['help']) ?></p><?php endif; ?>
            <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <div class="form-actions sticky"><button class="btn btn-primary">Ayarları kaydet</button></div>
</form>
