<?php /** @var array $o @var string $country @var array $lines */ $missing = array_filter($lines, fn($l) => $l['missing']); ?>
<section class="card">
    <h2>Yurt dışı gönderi (<?= e($country) ?>)</h2>
    <p class="small">Net <?= e(number_format(array_sum(array_column($lines, 'net_kg')), 3, ',', '')) ?> kg · brüt yaklaşık <?= e(number_format(array_sum(array_column($lines, 'gross_kg')), 3, ',', '')) ?> kg</p>
    <?php if ($missing): ?><p class="small text-danger"><?= count($missing) ?> üründe GTİP ya da ağırlık eksik; ETGB için ürün sayfasından tamamlayın.</p><?php endif; ?>
    <?php if (array_filter($lines, fn($l) => $l['battery'] !== 'none')): ?><p class="small text-danger">Siparişte lityum pilli ürün var: kargo firmasının kısıtlarını kontrol edin.</p><?php endif; ?>
    <a class="btn" href="<?= e(url('/yonetim/ihracat/gumruk/' . $o['id'])) ?>">Gümrük bilgisini indir (CSV)</a>
</section>
