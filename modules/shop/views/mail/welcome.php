<?php /** @var array $c */ ?>
<p>Merhaba <?= e($c['first_name']) ?>,</p>
<p><?= e(setting('site.name', 'Süpürgeci')) ?> ailesine hoş geldiniz. Hesabınızdan siparişlerinizi takip edebilir, adreslerinizi kaydedebilir ve her teslim edilen siparişten Süpürgeci puanı kazanabilirsiniz.</p>
<p><a href="<?= e(url('/hesabim')) ?>" style="display:inline-block;background:#0877b8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Hesabıma git</a></p>
