<?php /** @var array $groups @var array $selected */ ?>
<section class="card">
    <h2>Uyumlu modeller</h2>
    <input type="hidden" name="compat_form" value="1">
    <input type="hidden" name="compat_shown" value="<?= e(implode(',', $selected)) ?>">
    <?php if ($groups): ?>
        <label>Bu ürün hangi robotlara uyuyor? (Ctrl ile birden fazla seçin)
            <select name="compat_models[]" multiple size="10">
                <?php $cur = null; foreach ($groups as $g): if ($g['brand_name'] !== $cur): if ($cur !== null) echo '</optgroup>'; $cur = $g['brand_name']; ?><optgroup label="<?= e($cur) ?>"><?php endif; ?>
                    <option value="<?= (int) $g['id'] ?>" <?= in_array((int) $g['id'], $selected, true) ? 'selected' : '' ?>><?= e($g['brand_name'] . ' ' . $g['name']) ?></option>
                <?php endforeach; if ($cur !== null) echo '</optgroup>'; ?>
            </select>
        </label>
        <p class="help">Ürün adında marka ve model geçiyorsa kaydederken kendiliğinden eşleşir.</p>
    <?php else: ?>
        <p class="muted small">Henüz cihaz modeli yok. <a href="<?= e(url('/yonetim/parca-bulucu')) ?>">Parça bulucu</a> sayfasından ekleyebilirsiniz.</p>
    <?php endif; ?>
</section>
