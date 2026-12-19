<?php /** @var array $entries @var string $channel @var array $channels */ ?>
<div class="toolbar tabs">
    <?php foreach ($channels as $c): ?><a class="<?= $c === $channel ? 'is-active' : '' ?>" href="<?= e(url('/yonetim/sistem/kayitlar?kanal=' . $c)) ?>"><?= e($c) ?></a><?php endforeach; ?>
</div>
<section class="card"><table class="table">
    <thead><tr><th>Zaman</th><th>Seviye</th><th>Mesaj</th><th>Ayrıntı</th></tr></thead>
    <tbody>
    <?php foreach ($entries as $l): ?>
        <tr><td class="nowrap small"><?= e(date('d.m H:i:s', strtotime((string) ($l['time'] ?? 'now')))) ?></td>
            <td><span class="badge badge-<?= ['error' => 'err', 'warning' => 'warn'][$l['level'] ?? ''] ?? 'muted' ?>"><?= e($l['level'] ?? '') ?></span></td>
            <td><?= e($l['message'] ?? '') ?></td><td><code class="small wrap"><?= e(json_encode($l['context'] ?? [], JSON_UNESCAPED_UNICODE)) ?></code></td></tr>
    <?php endforeach; ?>
    <?php if (!$entries): ?><tr><td colspan="4" class="muted">Kayıt yok.</td></tr><?php endif; ?>
    </tbody>
</table></section>
