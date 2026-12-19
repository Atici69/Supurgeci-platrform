<?php
/**
 * Süpürgeci Platform — önyükleme.
 *
 * Tek görevi: sabitleri tanımlamak, sınıf yükleyiciyi kurmak ve
 * yardımcı fonksiyonları yüklemek. Uygulamayı App::boot() başlatır.
 */
declare(strict_types=1);

define('SP_ROOT', dirname(__DIR__));
define('SP_VERSION', '0.1.0');
define('SP_START', microtime(true));

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Istanbul');

/*
 * Sınıf yükleyici (PSR-4 benzeri, Composer gerektirmez):
 *   Sp\Core\Http\Router          -> core/Http/Router.php
 *   Sp\Modules\Catalog\Product   -> modules/catalog/src/Product.php
 */
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Sp\\Core\\')) {
        $file = SP_ROOT . '/core/' . str_replace('\\', '/', substr($class, 8)) . '.php';
    } elseif (str_starts_with($class, 'Sp\\Modules\\')) {
        $rest = substr($class, 11);
        $parts = explode('\\', $rest, 2);
        $dir = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $parts[0]));
        $file = SP_ROOT . '/modules/' . $dir . '/src/' . str_replace('\\', '/', $parts[1] ?? 'Module') . '.php';
    } elseif (str_starts_with($class, 'Sp\\Tests\\')) {
        $file = SP_ROOT . '/tests/' . str_replace('\\', '/', substr($class, 9)) . '.php';
    } else {
        return;
    }
    if (is_file($file)) {
        require $file;
    }
});

require SP_ROOT . '/core/Support/helpers.php';
