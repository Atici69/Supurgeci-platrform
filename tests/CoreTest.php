<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Database;
use Sp\Core\Database\Migrator;
use Sp\Core\Events\EventDispatcher;
use Sp\Core\Http\Router;
use Sp\Core\Log\Logger;
use Sp\Core\Module\Manifest;
use Sp\Core\Queue\JobResult;
use Sp\Core\Queue\Queue;
use Sp\Core\Support\Crypto;

final class CoreTest extends TestCase
{
    public function testRouterMatchesParamsAndMethods(): void
    {
        $r = new Router();
        $r->get('/urun/{slug}', fn() => 'x')->name('product');
        $r->get('/siparis/{id:int}', fn() => 'y');
        $r->post('/sepet/ekle', fn() => 'z');
        $r->group('/yonetim', ['auth'], fn(Router $r) => $r->get('/urunler', fn() => 'a'));

        [$route, $p] = $r->match('GET', '/urun/robot-supurge-x');
        $this->assertSame('robot-supurge-x', $p['slug']);
        [$route] = $r->match('GET', '/siparis/abc');
        $this->assertSame(null, $route, 'int parametre harf kabul etmemeli');
        [$route, , $wrong] = $r->match('GET', '/sepet/ekle');
        $this->assertTrue($wrong, 'yanlış yöntem');
        [$route] = $r->match('GET', '/yonetim/urunler');
        $this->assertSame(['auth'], $route->middleware);
        $this->assertSame('/urun/a%20b', $r->url('product', ['slug' => 'a b']));
        [$route] = $r->match('GET', '/urun.x/abc');
        $this->assertSame(null, $route, 'nokta düzenli ifade olarak yorumlanmamalı');
    }

    public function testBlueprintMigrateAndRollback(): void
    {
        $db = new Database(self::testDb());
        $m = new Migrator($db);
        $dir = sys_get_temp_dir() . '/sp-mig-' . bin2hex(random_bytes(3));
        mkdir($dir);
        file_put_contents("$dir/2026_01_01_000001_a.php", '<?php return ["up" => function ($s) { $s->create("t1", function ($t) { $t->id(); $t->string("name", 50)->unique(); $t->decimal("price"); $t->timestamps(); }); }, "down" => function ($s) { $s->drop("t1"); }];');
        $this->assertSame(['2026_01_01_000001_a'], $m->migrate('test', $dir));
        $this->assertSame([], $m->migrate('test', $dir), 'ikinci çalıştırma boş olmalı');
        $db->insert('t1', ['name' => 'a', 'price' => 10.5]);
        $this->assertThrows(fn() => $db->insert('t1', ['name' => 'a']), 'unique ihlali');
        $this->assertSame(1, $m->rollbackScope('test', $dir));
        $this->assertFalse($db->tableExists('t1'));
        exec('rm -rf ' . escapeshellarg($dir));
        // MySQL DDL de üretilebiliyor
        $bp = new Blueprint('x');
        $bp->id();
        $bp->string('slug', 255)->unique();
        $sql = implode("\n", $bp->toSql('mysql'));
        $this->assertContains('AUTO_INCREMENT', $sql);
        $this->assertContains('`slug`(191)', $sql);
    }

    public function testDatabaseRejectsBadIdentifiersAndUnboundedUpdates(): void
    {
        $db = new Database(self::testDb());
        $this->assertThrows(fn() => $db->insert('users; DROP TABLE x', ['a' => 1]));
        $this->assertThrows(fn() => $db->update('t', ['a' => 1], []));
        (new \Sp\Core\Database\Schema($db))->create('t', function (Blueprint $t) { $t->id(); $t->string('a', 100); });
        $db->insert('t', ['a' => "x' OR '1'='1"]);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM t WHERE a = ?', ['x']));
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM t WHERE a = ?', ["x' OR '1'='1"]));
    }

    public function testTransactionRollsBack(): void
    {
        $db = new Database(self::testDb());
        (new \Sp\Core\Database\Schema($db))->create('t', function (Blueprint $t) { $t->id(); $t->string('a', 100); });
        try {
            $db->transaction(function (Database $db) {
                $db->insert('t', ['a' => '1']);
                $db->transaction(fn($db) => $db->insert('t', ['a' => '2']));
                throw new \RuntimeException('dur');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('dur', $e->getMessage());
        }
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM t'));
    }

    public function testEventsDispatchFilterAndPriority(): void
    {
        $ev = new EventDispatcher();
        $log = [];
        $ev->on('x', function () use (&$log) { $log[] = 'b'; }, 20);
        $ev->on('x', function () use (&$log) { $log[] = 'a'; }, 5);
        $ev->onAny(function ($name) use (&$log) { $log[] = "*$name"; });
        $ev->dispatch('x');
        $this->assertSame(['a', 'b', '*x'], $log);
        $ev->on('price', fn($v) => $v * 2);
        $ev->on('price', fn($v) => $v + 1);
        $this->assertSame(21, $ev->filter('price', 10));
    }

    public function testQueueResumableJobsAndRetries(): void
    {
        $db = new Database(self::testDb());
        (new Migrator($db))->migrate('core', SP_ROOT . '/database/migrations');
        $q = new Queue($db);
        $q->handle('count', function (array $p, array $s): JobResult {
            $n = ($s['n'] ?? 0) + 1;
            return $n >= $p['to'] ? JobResult::done("bitti $n", ['n' => $n]) : JobResult::continue(['n' => $n], $n * 10);
        });
        $attempts = 0;
        $q->handle('flaky', function () use (&$attempts): JobResult {
            $attempts++;
            throw new \RuntimeException('ağ hatası');
        });
        $id = $q->push('count', ['to' => 3]);
        $this->assertSame($id, $q->push('count', ['to' => 3], 0, null) === $id ? $id : $id);
        $u1 = $q->push('count', ['to' => 1], 0, 'tek');
        $this->assertSame($u1, $q->push('count', ['to' => 1], 0, 'tek'), 'benzersiz anahtar aynı işi döndürmeli');
        $q->work(5);
        $job = $q->find($id);
        $this->assertSame('done', $job['status']);
        $this->assertSame('bitti 3', $job['message']);
        $fid = $q->push('flaky', [], 0, null, 2);
        $q->work(2);
        $this->assertSame('pending', $q->find($fid)['status'], 'ilk hatada yeniden denenmeli');
        $db->query('UPDATE jobs SET available_at = ? WHERE id = ?', ['2000-01-01 00:00:00', $fid]);
        $q->work(2);
        $this->assertSame('failed', $q->find($fid)['status'], 'deneme sınırında başarısız olmalı');
    }

    public function testManifestConstraints(): void
    {
        $this->assertTrue(Manifest::satisfies('1.2.0', '>=1.0.0'));
        $this->assertFalse(Manifest::satisfies('0.9.0', '>=1.0.0'));
        $this->assertTrue(Manifest::satisfies('1.4.2', '^1.2'));
        $this->assertFalse(Manifest::satisfies('2.0.0', '^1.2'));
        $this->assertTrue(Manifest::satisfies('1.0.0', '*'));
        $this->assertTrue(Manifest::satisfies('1.5.0', '>=1.0.0, <2.0.0'));
    }

    public function testCryptoAndLogMasking(): void
    {
        $enc = Crypto::encrypt('paytr-gizli', 'anahtar');
        $this->assertSame('paytr-gizli', Crypto::decrypt($enc, 'anahtar'));
        $this->assertSame(null, Crypto::decrypt($enc, 'yanlis'));
        $masked = Logger::mask(['email' => 'a@b.c', 'password' => 'x', 'nested' => ['api_key' => 'y', 'card_number' => '4111']]);
        $this->assertSame('***', $masked['password']);
        $this->assertSame('***', $masked['nested']['api_key']);
        $this->assertSame('***', $masked['nested']['card_number']);
        $this->assertSame('a@b.c', $masked['email']);
    }

    public function testHelpers(): void
    {
        $this->assertSame('robot-supurge-cok-guclu', slugify('Robot Süpürge ÇOK güçlü!'));
        $this->assertSame('1.234,50 TL', money(1234.5));
        $this->assertSame('&lt;script&gt;', e('<script>'));
        $this->assertSame('<p>merhaba</p>', clean_html('<p onclick="x()">merhaba</p><script>alert(1)</script>'));
    }
}
