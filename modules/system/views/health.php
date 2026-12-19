<?php /** @var array $checks @var array $info @var array $tasks @var array $scheduled @var array $jobCounts */ ?>
<div class="toolbar">
    <a class="btn" href="<?= e(url('/yonetim/sistem/isler')) ?>">Arka plan işleri</a>
    <a class="btn" href="<?= e(url('/yonetim/sistem/kayitlar')) ?>">Sistem kayıtları</a>
    <a class="btn" href="<?= e(url('/yonetim/sistem/islem-gecmisi')) ?>">İşlem geçmişi</a>
</div>
<div class="grid-2">
    <section class="card"><h2>Sunucu</h2><table class="table"><tbody>
        <?php foreach ($info as $k => $v): ?><tr><td><?= e($k) ?></td><td><?= e($v) ?></td></tr><?php endforeach; ?>
    </tbody></table></section>
    <section class="card"><h2>Gereksinimler</h2><table class="table"><tbody>
        <?php foreach ($checks as [$n, $ok, $note]): ?><tr><td><?= e($n) ?></td><td class="<?= $ok ? 'ok' : 'err' ?>"><?= $ok ? '✔' : '✘' ?> <?= e($note) ?></td></tr><?php endforeach; ?>
    </tbody></table></section>
</div>
<section class="card"><h2>Zamanlanmış görevler</h2><table class="table">
    <thead><tr><th>Görev</th><th>Sıklık</th><th>Son çalışma</th><th>Sonuç</th></tr></thead><tbody>
    <?php $byName = array_column($tasks, null, 'name'); foreach ($scheduled as $name => $min): $t = $byName[$name] ?? null; ?>
        <tr><td><code><?= e($name) ?></code></td><td><?= $min >= 60 ? e($min / 60) . ' saatte bir' : e($min) . ' dakikada bir' ?></td><td><?= e(ago($t['last_run_at'] ?? null)) ?></td><td><?= e($t['last_status'] ?? '—') ?></td></tr>
    <?php endforeach; ?>
</tbody></table>
<p class="small muted">cPanel › Cron Jobs: <code>*/5 * * * * php <?= e(app()->path('cron.php')) ?> &gt;/dev/null 2&gt;&amp;1</code></p></section>
<section class="card"><h2>İş kuyruğu</h2><p><?php foreach ($jobCounts as $c): ?><span class="badge"><?= e($c['status']) ?>: <?= (int) $c['n'] ?></span> <?php endforeach; ?><?= $jobCounts ? '' : '<span class="muted">Boş</span>' ?></p></section>
