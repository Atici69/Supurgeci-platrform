<?php
/**
 * Süpürgeci Platform — tek giriş noktası.
 * Tüm istekler .htaccess ile buraya yönlendirilir.
 */
declare(strict_types=1);

require __DIR__ . '/core/bootstrap.php';

use Sp\Core\App;
use Sp\Core\Config;
use Sp\Core\Http\Request;

$config = Config::load();
if (function_exists('ini_set')) {
    ini_set('display_errors', $config->get('app.debug') ? '1' : '0');
}
error_reporting(E_ALL);

// Kurulum yapılmamışsa kurulum sihirbazına git
if (!$config->exists()) {
    require __DIR__ . '/core/Install/wizard.php';
    exit;
}

$app = new App($config);
$basePath = rtrim((string) parse_url((string) $config->get('app.url', ''), PHP_URL_PATH), '/');
$app->handle(Request::fromGlobals($basePath))->send();
