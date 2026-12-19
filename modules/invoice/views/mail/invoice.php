<?php /** @var array $o @var array $inv */ ?>
<p>Merhaba,</p>
<p><strong><?= e($o['number']) ?></strong> numaralı siparişinizin faturası hazır<?= $inv['number'] !== '' ? ' (fatura no: ' . e($inv['number']) . ')' : '' ?>.</p>
<p><a href="<?= e($inv['pdf_path'] !== '' ? url('/siparis/' . $o['track_token'] . '/fatura') : $inv['pdf_url']) ?>" style="display:inline-block;background:#0877b8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600">Faturayı indir (PDF)</a></p>
<p style="color:#64748b;font-size:13px">Faturanıza dilediğiniz zaman sipariş sayfanızdan da ulaşabilirsiniz.</p>
