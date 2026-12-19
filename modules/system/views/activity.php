<?php /** @var array $rows */ ?>
<section class="card"><table class="table">
    <thead><tr><th>Zaman</th><th>Kullanıcı</th><th>İşlem</th><th>Kayıt</th><th>Ayrıntı</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
        <tr><td class="nowrap small"><?= e(date('d.m.Y H:i', strtotime((string) $a['created_at']))) ?></td><td><?= e($a['user_name'] ?? 'Sistem') ?></td>
            <td><code><?= e($a['action']) ?></code></td><td><?= e($a['subject_type']) ?> <?= $a['subject_id'] ? '#' . (int) $a['subject_id'] : '' ?></td>
            <td><code class="small wrap"><?= e(mb_strimwidth((string) $a['details'], 0, 160, '…')) ?></code></td><td class="small"><?= e($a['ip']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></section>
<?= $this->insert('system::pagination', get_defined_vars()) ?>
