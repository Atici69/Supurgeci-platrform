<?php /** @var array $roles @var array $perms @var array $grants */ ?>
<form class="card" method="post" action="<?= e(url('/yonetim/kullanicilar/roller')) ?>">
    <?= csrf_field() ?>
    <p class="muted">Yönetici rolü her zaman tüm izinlere sahiptir. İzinler kurulu modüllerden gelir.</p>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>İzin</th><?php foreach ($roles as $r): ?><th class="center"><?= e($r['name']) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php $mod = null; foreach ($perms as $p): ?>
            <?php if ($p['module'] !== $mod): $mod = $p['module']; ?><tr class="row-group"><td colspan="<?= count($roles) + 1 ?>"><?= e($mod) ?></td></tr><?php endif; ?>
            <tr><td><?= e($p['label']) ?> <code class="small"><?= e($p['slug']) ?></code></td>
                <?php foreach ($roles as $r): ?>
                    <td class="center"><?php if ($r['slug'] === 'admin'): ?>✔<?php else: ?>
                        <input type="checkbox" name="grant[<?= (int) $r['id'] ?>][<?= e($p['slug']) ?>]" value="1" <?= isset($grants[(int) $r['id']][$p['slug']]) ? 'checked' : '' ?>><?php endif; ?></td>
                <?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <div class="form-actions"><button class="btn btn-primary">İzinleri kaydet</button></div>
</form>
