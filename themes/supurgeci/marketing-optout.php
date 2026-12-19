<?php /** Kampanya iletisinden çıkış sayfası. */ $this->extend('layout', ['title' => $title, 'canonical' => $canonical, 'noindex' => true]); ?>
<div class="container shop-page">
    <article class="box" style="max-width:560px;margin:40px auto">
        <h1>Kampanya iletileri</h1>
        <?php if (!$valid): ?>
            <p>Bu bağlantı geçersiz ya da eksik kopyalanmış. İzinlerinizi <a href="<?= e(url('/hesabim/bilgiler')) ?>">hesabınızdan</a> değiştirebilirsiniz.</p>
        <?php elseif ($done): ?>
            <p><b><?= e($recipient) ?></b> adresine artık <?= e(mb_strtolower($channel)) ?> ile kampanya iletisi gönderilmeyecek.</p>
            <p class="muted small">Sipariş ve kargo bilgilendirmeleri ticari ileti olmadığı için gelmeye devam eder.</p>
        <?php else: ?>
            <p><b><?= e($recipient) ?></b> için <?= e(mb_strtolower($channel)) ?> ile kampanya iletilerini durdurmak istiyor musunuz?</p>
            <form method="post" action="<?= e(url('/ileti-iptal/' . $token)) ?>"><?= csrf_field() ?><button class="btn btn-primary">Evet, iletileri durdur</button></form>
        <?php endif; ?>
    </article>
</div>
