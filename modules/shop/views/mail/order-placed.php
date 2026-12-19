<?php /** @var array $o */ ?>
<p>Merhaba <?= e($o['customer_name']) ?>,</p>
<p><strong><?= e($o['number']) ?></strong> numaralı siparişinizi aldık, teşekkür ederiz.</p>
<?php if ($o['payment_status'] === 'paid'): ?><p>Ödemeniz alındı. Siparişinizi hazırlamaya başladık.</p><?php endif; ?>
<?= $this->insert('shop::mail/_items', ['o' => $o]) ?>
<p>Teslimat adresi: <?= e(\Sp\Modules\Shop\Address::oneLine($o['shipping'])) ?></p>
<p><a href="<?= e(url('/siparis/' . $o['track_token'])) ?>" style="display:inline-block;background:#0877b8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Siparişimi görüntüle</a></p>
<p style="color:#5d6e86;font-size:13px">Ürün robotunuza uymazsa ücretsiz değiştiriyoruz. Sorunuz olursa bu e-postayı yanıtlayabilirsiniz.</p>
