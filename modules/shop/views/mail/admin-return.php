<?php /** @var array $o @var string $type @var string $reason @var string $note */ ?>
<p><?= $type === 'exchange' ? 'Değişim' : 'İade' ?> talebi: <strong><?= e($o['number']) ?></strong> · <?= e($o['customer_name']) ?> (<?= e($o['email']) ?>)</p>
<p>Sebep: <?= e($reason) ?><?= $note !== '' ? '<br>Not: ' . nl2br(e($note)) : '' ?></p>
<p><a href="<?= e(url('/yonetim/iadeler?durum=requested')) ?>">Talepleri yönetimde aç</a></p>
