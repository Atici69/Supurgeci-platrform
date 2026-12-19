<?php /** @var array $p @var string $question @var string $name @var string $email */ ?>
<p><strong><?= e($p['name']) ?></strong> ürünü için yeni bir soru var.</p>
<p style="background:#f0f4f9;padding:12px;border-radius:8px"><?= nl2br(e($question)) ?></p>
<p><?= e($name) ?> · <?= e($email) ?></p>
<p><a href="<?= e(url('/yonetim/sorular')) ?>" style="color:#0877b8">Panelde cevapla</a></p>
