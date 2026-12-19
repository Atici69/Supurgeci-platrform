<?php /** @var array $brands @var \Sp\Modules\Media\MediaService $media */ ?>
<div class="toolbar"><a class="btn btn-primary" href="<?= e(url('/yonetim/markalar/yeni')) ?>">Yeni marka</a></div>
<section class="card"><table class="table">
    <thead><tr><th></th><th>Marka</th><th>Adres</th><th class="right">Ürün</th><th>Vitrinde</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($brands as $b): ?>
        <tr><td><?php if ($b['logo']): ?><img class="thumb" src="<?= e($media->url($b['logo'], 'thumb')) ?>" alt=""><?php endif; ?></td>
            <td><a href="<?= e(url('/yonetim/markalar/' . $b['id'])) ?>"><?= e($b['name']) ?></a></td><td><code>/marka/<?= e($b['slug']) ?></code></td>
            <td class="right"><?= (int) $b['product_count'] ?></td><td><?= $b['featured'] ? '✔' : '—' ?></td>
            <td class="right"><form method="post" action="<?= e(url('/yonetim/markalar/' . $b['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Marka silinsin mi?">Sil</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$brands): ?><tr><td colspan="6" class="muted">Henüz marka yok.</td></tr><?php endif; ?>
    </tbody>
</table></section>
