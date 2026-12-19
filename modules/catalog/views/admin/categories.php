<?php /** @var array $all @var array $options @var array $counts */ ?>
<div class="toolbar"><a class="btn btn-primary" href="<?= e(url('/yonetim/kategoriler/yeni')) ?>">Yeni kategori</a></div>
<section class="card"><table class="table">
    <thead><tr><th>Kategori</th><th>Adres</th><th class="right">Ürün</th><th>Menüde</th><th>Durum</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($options as $id => $label): $c = $all[$id]; ?>
        <tr><td><a href="<?= e(url('/yonetim/kategoriler/' . $id)) ?>"><?= e($label) ?></a></td><td><code>/kategori/<?= e($c['slug']) ?></code></td>
            <td class="right"><?= (int) ($counts[$id] ?? 0) ?></td><td><?= $c['in_menu'] ? '✔' : '—' ?></td>
            <td><span class="badge badge-<?= $c['active'] ? 'ok' : 'muted' ?>"><?= $c['active'] ? 'Aktif' : 'Pasif' ?></span></td>
            <td class="right"><form method="post" action="<?= e(url('/yonetim/kategoriler/' . $id . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Kategori silinsin mi?">Sil</button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></section>
