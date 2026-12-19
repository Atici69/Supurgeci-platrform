<?php /** @var array $pages */ ?>
<div class="toolbar"><a class="btn btn-primary" href="<?= e(url('/yonetim/sayfalar/yeni')) ?>">Yeni sayfa</a><a class="btn" href="<?= e(url('/yonetim/sayfalar/sss')) ?>">Sık sorulan sorular</a></div>
<section class="card"><table class="table">
    <thead><tr><th>Başlık</th><th>Adres</th><th>Alt bilgide</th><th>Durum</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pages as $p): ?>
        <tr><td><a href="<?= e(url('/yonetim/sayfalar/' . $p['id'])) ?>"><?= e($p['title']) ?></a><?= trim(strip_tags((string) $p['body'])) === '' ? ' <span class="badge badge-warn">İçerik boş</span>' : '' ?></td>
            <td><code>/sayfa/<?= e($p['slug']) ?></code></td><td><?= e(['kurumsal' => 'Kurumsal', 'yardim' => 'Yardım', '' => '—'][$p['footer_group']] ?? $p['footer_group']) ?></td>
            <td><span class="badge badge-<?= $p['active'] ? 'ok' : 'muted' ?>"><?= $p['active'] ? 'Yayında' : 'Kapalı' ?></span></td>
            <td class="right"><form method="post" action="<?= e(url('/yonetim/sayfalar/' . $p['id'] . '/sil')) ?>"><?= csrf_field() ?><button class="btn btn-small btn-danger" data-confirm="Sayfa silinsin mi?">Sil</button></form></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></section>
