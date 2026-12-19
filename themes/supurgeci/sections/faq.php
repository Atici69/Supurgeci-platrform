<?php
/** @var array $section @var \Sp\Modules\Storefront\Storefront $store */
$groups = $store->faqs();
if (!$groups) {
    return;
}
$ld = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => []];
?>
<section class="container section">
    <div class="section-head"><h2><?= e($section['title']) ?></h2><a class="more" href="<?= e(url('/sss')) ?>">Tüm sorular →</a></div>
    <div class="faq">
        <?php foreach (array_slice($groups, 0, 2, true) as $grp => $items): ?>
            <div><h3><?= e($grp) ?></h3>
                <?php foreach (array_slice($items, 0, 4) as $f):
                    $ld['mainEntity'][] = ['@type' => 'Question', 'name' => $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags((string) $f['answer'])]]; ?>
                    <details><summary><?= e($f['question']) ?></summary><div><?= clean_html((string) $f['answer']) ?></div></details>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</section>
