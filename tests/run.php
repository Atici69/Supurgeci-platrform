<?php
/**
 * Bağımlılıksız test çalıştırıcı.
 *   php tests/run.php            tüm testler
 *   php tests/run.php Router     adı "Router" içeren test dosyaları
 *
 * Her test dosyası tests/*Test.php, Sp\Tests\TestCase'i genişleten bir sınıf
 * içerir; adı "test" ile başlayan her yöntem bir testtir. Testler bellek içi
 * SQLite ile yalıtılmış bir uygulama örneği kullanır.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/core/bootstrap.php';

$filter = $argv[1] ?? '';
$files = glob(__DIR__ . '/*Test.php') ?: [];
sort($files);
$pass = $fail = 0;
$failures = [];
$start = microtime(true);

foreach ($files as $file) {
    $class = 'Sp\\Tests\\' . basename($file, '.php');
    if ($filter !== '' && !str_contains($class, $filter)) {
        continue;
    }
    require_once $file;
    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        $t = new $class();
        try {
            $t->setUp();
            $t->$method();
            $pass++;
            echo '.';
        } catch (Throwable $e) {
            $fail++;
            echo 'F';
            $failures[] = sprintf("%s::%s\n    %s\n    %s:%d", $class, $method, $e->getMessage(), $e->getFile(), $e->getLine());
        } finally {
            $t->tearDown();
        }
    }
}

echo "\n\n";
foreach ($failures as $f) {
    echo "✘ $f\n\n";
}
printf("%d test geçti, %d başarısız (%.2f sn)\n", $pass, $fail, microtime(true) - $start);
exit($fail ? 1 : 0);
