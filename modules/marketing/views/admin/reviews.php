<?php /** @var array $rows @var string $status */ ?>
<div class="toolbar"><?php foreach (['pending' => 'Onay bekleyen', 'approved' => 'Yayında', 'rejected' => 'Reddedilen'] as $k => $v): ?>
    <a class="btn <?= $status === $k ? 'btn-primary' : 'btn-ghost' ?>" href="?durum=<?= $k ?>"><?= $v ?></a><?php endforeach; ?></div>
<?php foreach ($rows as $rv): ?>
<section class="card">
    <div class="card-head"><h2><?= str_repeat('★', (int) $rv['rating']) ?> <?= e($rv['title']) ?></h2>
        <span class="small"><a href="<?= e(url('/yonetim/urunler/' . $rv['product_id'])) ?>"><?= e((string) $rv['product_name']) ?></a> · <?= e($rv['name']) ?><?= $rv['verified'] ? ' · <span class="badge badge-ok">Satın aldı</span>' : '' ?> · <?= e(date('d.m.Y H:i', strtotime((string) $rv['created_at']))) ?></span></div>
    <p><?= nl2br(e($rv['body'])) ?></p>
    <form class="form" method="post" action="<?= e(url('/yonetim/yorumlar/' . $rv['id'])) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($status) ?>">
        <label>Mağaza yanıtı (isteğe bağlı)<textarea name="reply" rows="2"><?= e($rv['reply']) ?></textarea></label>
        <div class="form-actions"><button class="btn btn-primary" name="status" value="approved">Yayınla</button>
            <button class="btn btn-danger" name="status" value="rejected">Reddet</button></div>
    </form>
</section>
<?php endforeach; ?>
<?php if (!$rows): ?><section class="card"><p class="muted">Bu listede yorum yok.</p></section><?php endif; ?>
