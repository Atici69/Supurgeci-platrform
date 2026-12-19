<?php /** @var array $q @var string $answer */ ?>
<p>Merhaba,</p>
<p><strong><?= e($q['product_name']) ?></strong> hakkındaki sorunuzu cevapladık.</p>
<p style="color:#5d6e86"><?= nl2br(e($q['question'])) ?></p>
<p style="background:#f0f4f9;padding:12px;border-radius:8px"><?= nl2br(e($answer)) ?></p>
<p><a href="<?= e(url('/urun/' . $q['slug'])) ?>" style="color:#0877b8">Ürünü görüntüle</a></p>
