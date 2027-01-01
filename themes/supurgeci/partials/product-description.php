<?php
/**
 * Ürün açıklaması şablonu (ProductDescription::build çıktısı). Verisi olmayan bölüm zaten gelmez.
 * @var array $desc
 */
require_once dirname(__DIR__) . '/icons.php';
use Sp\Modules\Catalog\ProductDescription;

$sections = $desc['sections'] ?? [];
$titled = array_values(array_filter($sections, fn($s) => ($s['title'] ?? '') !== ''));
/** "Emiş gücü: 10000 Pa" → kalın anahtar + değer */
$kvLine = function (string $line): string {
    $kv = ProductDescription::kv($line);
    return $kv ? '<b>' . e($kv['k']) . ':</b> ' . e($kv['v']) : e($line);
};
?>
<div class="pdx">
    <?php if (count($titled) >= 3): ?>
        <nav class="pdx-toc" aria-label="Açıklama bölümleri">
            <?php foreach ($titled as $s): ?><a href="#pdx-<?= e($s['id']) ?>"><?= e($s['title']) ?></a><?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <?php foreach ($sections as $s): ?>
        <?php if ($s['type'] === 'link'): ?>
            <p class="pdx-more"><?php foreach ($s['items'] as $l): ?><a href="<?= e($l['url']) ?>"><?= e($l['label']) ?> <?= ic('arrow', 16) ?></a><?php endforeach; ?></p>
            <?php continue; endif; ?>
        <section class="pdx-sec pdx-t-<?= e($s['type']) ?>" id="pdx-<?= e($s['id']) ?>">
            <?php if ($s['title'] !== ''): ?><h3><?= e($s['title']) ?></h3><?php endif; ?>
            <?php switch ($s['type']):
                case 'paras': ?>
                    <?php foreach ($s['items'] as $t): ?><p><?= $kvLine($t) ?></p><?php endforeach; ?>
                    <?php break;
                case 'bullets': ?>
                    <ul class="<?= $s['id'] === 'kutu-icerigi' ? 'pdx-box' : 'pdx-list' ?>">
                        <?php foreach ($s['items'] as $t): ?><li><span class="pdx-ic"><?= ic($s['id'] === 'kutu-icerigi' ? 'box' : 'check', 16) ?></span><span><?= $kvLine($t) ?></span></li><?php endforeach; ?>
                    </ul>
                    <?php break;
                case 'steps': ?>
                    <ol class="pdx-steps"><?php foreach ($s['items'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ol>
                    <?php break;
                case 'table': ?>
                    <table class="specs"><tbody><?php foreach ($s['items'] as $r): ?><tr><th><?= e($r['k']) ?></th><td><?= e($r['v']) ?></td></tr><?php endforeach; ?></tbody></table>
                    <?php break;
                case 'service': ?>
                    <div class="pdx-service">
                        <?php foreach ($s['items'] as $c): ?>
                            <div><span class="ti"><?= ic($c['icon'], 20) ?></span><span><strong><?= e($c['title']) ?></strong> <?= e($c['text']) ?><?php if (!empty($c['url'])): ?> <a href="<?= e($c['url']) ?>">İade ve değişim koşulları</a><?php endif; ?></span></div>
                        <?php endforeach; ?>
                    </div>
                    <?php break;
            endswitch; ?>
        </section>
    <?php endforeach; ?>
</div>
