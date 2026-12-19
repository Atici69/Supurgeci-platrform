<?php /** @var array|null $x */ $x = $x ?? ['hs_code' => '', 'origin' => 'TR', 'net_weight' => 0, 'length' => 0, 'width' => 0, 'height' => 0, 'battery' => 'none', 'exportable' => 1, 'name_en' => '', 'description_en' => '']; ?>
<section class="card">
    <h2>Yurt dışı satış (mikro ihracat)</h2>
    <input type="hidden" name="export_form" value="1">
    <div class="grid-3">
        <label>GTİP kodu<input name="export[hs_code]" value="<?= e((string) $x['hs_code']) ?>" placeholder="ör. 8508.70.00.00.00" maxlength="20"></label>
        <label>Menşe ülke<input name="export[origin]" value="<?= e((string) $x['origin']) ?>" maxlength="2" placeholder="TR, CN…"></label>
        <label>Net ağırlık (kg)<input name="export[net_weight]" value="<?= (float) $x['net_weight'] ?: '' ?>" inputmode="decimal"></label>
        <label>En (cm)<input name="export[length]" value="<?= (float) $x['length'] ?: '' ?>" inputmode="decimal"></label>
        <label>Boy (cm)<input name="export[width]" value="<?= (float) $x['width'] ?: '' ?>" inputmode="decimal"></label>
        <label>Yükseklik (cm)<input name="export[height]" value="<?= (float) $x['height'] ?: '' ?>" inputmode="decimal"></label>
    </div>
    <label>Pil<select name="export[battery]"><?php foreach (\Sp\Modules\Export\Export::BATTERY as $k => $v): ?><option value="<?= e($k) ?>" <?= $x['battery'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
    <label class="check"><input type="checkbox" name="export[exportable]" value="1" <?= $x['exportable'] ? 'checked' : '' ?>> Yurt dışına satılabilir</label>
    <label>İngilizce ürün adı<input name="export[name_en]" value="<?= e((string) $x['name_en']) ?>" maxlength="255"></label>
    <label>İngilizce açıklama<textarea name="export[description_en]" rows="4"><?= e((string) $x['description_en']) ?></textarea></label>
    <p class="help">GTİP ve ağırlık gümrük beyannamesinde (ETGB) ve faturada kullanılır. Lityum pilli ürünler bazı ülkelere ve kargo firmalarına kısıtlı gönderilir.</p>
</section>
