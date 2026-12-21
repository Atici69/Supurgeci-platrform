<?php /** @var array $r @var array $policy */
$opts = array_map(fn($o) => $policy['options'][$o]['label'] ?? $o, (array) json_decode((string) $r['options'], true));
?>
<p style="background:#f0f4f9;padding:12px;border-radius:8px">
    <strong><?= e($r['brand_text'] . ' ' . $r['model_text']) ?></strong><br>
    Durum: <?= e($policy['conditions'][$r['condition_code']]['label'] ?? (\Sp\Modules\Buyback\Buyback::LEGACY_CONDITIONS[$r['condition_code']] ?? $r['condition_code'])) ?><?= $opts ? ' · ' . e(implode(', ', $opts)) : '' ?>
</p>
