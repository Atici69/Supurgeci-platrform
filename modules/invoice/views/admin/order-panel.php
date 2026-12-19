<?php /** @var array $o @var array $list @var \Sp\Modules\Invoice\Provider|null $provider @var bool $active */
$st = ['pending' => 'Bekliyor', 'issued' => 'Kesildi', 'failed' => 'Hata', 'cancelled' => 'İptal'];
$issued = array_values(array_filter($list, fn($i) => $i['status'] === 'issued')); ?>
<section class="card">
    <h2>Fatura</h2>
    <?php foreach ($list as $i): ?>
        <p class="small"><strong><?= e($st[$i['status']] ?? $i['status']) ?></strong><?= $i['number'] !== '' ? ' · ' . e($i['number']) : '' ?>
            <?= $i['pdf_path'] !== '' ? ' · <a href="' . e(url('/yonetim/e-fatura/pdf/' . $i['id'])) . '" target="_blank">PDF</a>' : '' ?>
            <?= $i['status'] === 'failed' ? '<br><span class="text-danger">' . e(mb_substr((string) $i['error'], 0, 200)) . '</span>' : '' ?></p>
    <?php endforeach; ?>
    <?php if (!$issued && $o['payment_status'] === 'paid' && $provider && $active): ?>
        <form method="post" action="<?= e(url('/yonetim/e-fatura/kes/' . $o['id'])) ?>"><?= csrf_field() ?><button class="btn btn-primary"><?= e($provider->label()) ?> ile fatura kes</button></form>
    <?php endif; ?>
    <form class="form" method="post" action="<?= e(url('/yonetim/e-fatura/yukle/' . $o['id'])) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Fatura PDF'i yükle<input type="file" name="pdf" accept="application/pdf" required></label>
        <label>Fatura no<input name="number" maxlength="40" placeholder="isteğe bağlı"></label>
        <div class="form-actions"><button class="btn"><?= $issued ? 'Faturayı değiştir' : 'Yükle ve müşteriye bildir' ?></button></div>
    </form>
</section>
