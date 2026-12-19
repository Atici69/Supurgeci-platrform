<?php /** @var array $c @var int $bonus */ ?>
<p>Merhaba <?= e($c['first_name']) ?>,</p>
<p>Doğum gününüz kutlu olsun! Hesabınıza <strong><?= (int) $bonus ?> Süpürgeci puanı</strong> hediye ettik. Bir sonraki alışverişinizde <?= e(money($bonus)) ?> indirim olarak kullanabilirsiniz.</p>
<p><a href="<?= e(url('/hesabim')) ?>" style="color:#0877b8">Puanlarımı gör</a></p>
