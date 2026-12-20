<?php
/**
 * Zamanlanmış görevler + iş kuyruğu.
 * cPanel › Cron Jobs (her 5 dakikada bir):
 *   /usr/local/bin/php /home/KULLANICI/supurgeci.com.tr/cron.php >/dev/null 2>&1
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Yalnızca komut satırından çalışır.');
}

require __DIR__ . '/core/bootstrap.php';

use Sp\Core\App;
use Sp\Core\Config;

$lock = @fopen(__DIR__ . '/storage/tmp/cron.lock', 'c');
// flock kapalıysa kilitsiz devam edilir (iş kuyruğu kendi kaydıyla çakışmayı önler)
if ($lock && function_exists('flock') && !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);   // önceki çalışma sürüyor
}

$app = new App(Config::load());
if (!$app->installed()) {
    exit(0);
}
$app->boot();
$ran = $app->scheduler()->runDue();
$stats = $app->queue()->work((int) ($argv[1] ?? 240));
$app->settings()->set('system.cron_last_run', date('Y-m-d H:i:s'));
if ($ran || array_sum($stats)) {
    $app->logger()->info('cron', ['tasks' => $ran, 'jobs' => $stats], 'cron');
}
if ($lock && function_exists('flock')) {
    flock($lock, LOCK_UN);
}
