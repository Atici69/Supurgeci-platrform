<?php /** @var string $body @var string $optOut @var bool $test */ ?>
<?php if ($test): ?><p style="background:#fff4d6;padding:8px;border-radius:6px;font-size:13px">Bu bir deneme e-postasıdır, müşterilere gönderilmedi.</p><?php endif; ?>
<?= clean_html($body) ?>
<?php if ($optOut !== ''): ?><p style="color:#8a97a8;font-size:12px;margin-top:24px">Bu e-postayı kampanya iletilerine onay verdiğiniz için aldınız. <a href="<?= e($optOut) ?>" style="color:#8a97a8">İletileri durdurmak için tıklayın.</a></p><?php endif; ?>
