<?php /** @var array $c @var string $link */ ?>
<p>Merhaba <?= e($c['first_name']) ?>,</p>
<p>Şifrenizi yenilemek için aşağıdaki bağlantıya tıklayın. Bağlantı 1 saat geçerlidir.</p>
<p><a href="<?= e($link) ?>" style="display:inline-block;background:#0877b8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Şifremi yenile</a></p>
<p style="color:#5d6e86;font-size:13px">Bu isteği siz yapmadıysanız bu e-postayı dikkate almayın; şifreniz değişmez.</p>
