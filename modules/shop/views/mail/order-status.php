<?php /** @var array $o @var string $status @var string $note */ ?>
<p>Merhaba <?= e($o['customer_name']) ?>,</p>
<?php if ($status === 'processing'): ?><p><strong><?= e($o['number']) ?></strong> numaralı siparişinizin ödemesi onaylandı, hazırlamaya başladık.</p>
<?php elseif ($status === 'shipped'): ?><p><strong><?= e($o['number']) ?></strong> numaralı siparişiniz kargoya verildi.</p>
<p>Kargo: <strong><?= e($o['carrier_label']) ?></strong> · Takip numarası: <strong><?= e($o['tracking_number']) ?></strong><?php if ($o['tracking_url']): ?><br><a href="<?= e($o['tracking_url']) ?>" style="color:#0877b8">Kargonu takip et</a><?php endif; ?></p>
<?php elseif ($status === 'delivered'): ?><p><strong><?= e($o['number']) ?></strong> numaralı siparişiniz teslim edildi. Bizi tercih ettiğiniz için teşekkür ederiz.</p>
<?php if ((int) $o['points_earned'] > 0): ?><p>Bu siparişten <strong><?= (int) $o['points_earned'] ?> Süpürgeci puanı</strong> kazandınız; bir sonraki alışverişinizde TL olarak kullanabilirsiniz.</p><?php endif; ?>
<?php elseif ($status === 'cancelled'): ?><p><strong><?= e($o['number']) ?></strong> numaralı siparişiniz iptal edildi.<?= $o['payment_status'] === 'paid' ? ' Ödemeniz kartınıza iade edilecek; bankanıza göre birkaç iş günü sürebilir.' : '' ?></p>
<?php elseif ($status === 'refunded'): ?><p><strong><?= e($o['number']) ?></strong> numaralı siparişinizin ücret iadesi yapıldı. Bankanıza göre hesabınıza yansıması birkaç iş günü sürebilir.</p>
<?php endif; ?>
<?php if ($note !== ''): ?><p style="background:#f0f4f9;padding:12px;border-radius:8px"><?= nl2br(e($note)) ?></p><?php endif; ?>
<p><a href="<?= e(url('/siparis/' . $o['track_token'])) ?>" style="display:inline-block;background:#0877b8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Siparişimi görüntüle</a></p>
