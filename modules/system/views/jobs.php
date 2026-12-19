<?php /** @var array $rows @var string $status */ ?>
<div class="toolbar tabs">
    <?php foreach (['' => 'Tümü', 'pending' => 'Bekleyen', 'running' => 'Çalışan', 'done' => 'Biten', 'failed' => 'Başarısız'] as $k => $l): ?>
        <a class="<?= $status === $k ? 'is-active' : '' ?>" href="<?= e(url('/yonetim/sistem/isler' . ($k ? '?durum=' . $k : ''))) ?>"><?= e($l) ?></a>
    <?php endforeach; ?>
</div>
<section class="card"><table class="table">
    <thead><tr><th>#</th><th>Tür</th><th>Durum</th><th>İlerleme</th><th>Mesaj</th><th>Deneme</th><th>Güncellendi</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $j): ?>
        <tr><td><?= (int) $j['id'] ?></td><td><code><?= e($j['type']) ?></code></td>
            <td><span class="badge badge-<?= ['done' => 'ok', 'failed' => 'err', 'running' => 'info'][$j['status']] ?? 'muted' ?>"><?= e($j['status']) ?></span></td>
            <td><progress max="100" value="<?= (int) $j['progress'] ?>"></progress></td><td class="small"><?= e($j['message']) ?></td>
            <td><?= (int) $j['attempts'] ?>/<?= (int) $j['max_attempts'] ?></td><td><?= e(ago($j['updated_at'])) ?></td>
            <td><?php if ($j['status'] === 'failed'): ?><form method="post" action="<?= e(url('/yonetim/sistem/isler/' . $j['id'] . '/tekrar')) ?>"><?= csrf_field() ?><button class="btn btn-small">Yeniden dene</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted">Kayıt yok.</td></tr><?php endif; ?>
    </tbody>
</table></section>
<?= $this->insert('system::pagination', get_defined_vars()) ?>
