<?php
declare(strict_types=1);

namespace Sp\Modules\Invoice;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('invoices', fn() => new Invoices($app));
        $app->queue()->handle('invoice.issue', fn(array $p) => $app->container->get('invoices')->issueJob($p));
        $ev = $app->events();
        $auto = function (string $when) use ($app) {
            return function (array $p) use ($app, $when) {
                if (setting('invoice.active') === '1' && setting('invoice.auto', 'off') === $when && $app->container->get('invoices')->current()) {
                    $app->container->get('invoices')->queueIssue((int) $p['id']);
                }
            };
        };
        $ev->on('order.paid', $auto('paid'));
        $ev->on('order.status_changed', function (array $p) use ($auto) {
            if ($p['to'] === 'shipped') {
                $auto('shipped')($p);
            }
        });
        // Sipariş ekranı paneli
        $ev->on('shop.admin.order_panels', function (array $panels, array $ctx) use ($app) {
            $panels[] = $app->view()->render('invoice::admin/order-panel', [
                'o' => $ctx['order'], 'list' => $app->db()->all('SELECT * FROM invoices WHERE order_id = ? ORDER BY id DESC', [(int) $ctx['order']['id']]),
                'provider' => $app->container->get('invoices')->current(), 'active' => setting('invoice.active') === '1',
            ]);
            return $panels;
        });
        // Müşterinin sipariş sayfasında "Faturayı indir"
        $ev->on('shop.order_page.boxes', function (array $boxes, array $ctx) use ($app) {
            $inv = $app->container->get('invoices')->forOrder((int) $ctx['order']['id']);
            if ($inv && ($inv['pdf_path'] !== '' || $inv['pdf_url'] !== '')) {
                $url = $inv['pdf_path'] !== '' ? url('/siparis/' . $ctx['order']['track_token'] . '/fatura') : $inv['pdf_url'];
                $boxes[] = '<section class="box"><h2>Fatura</h2><p>' . ($inv['number'] !== '' ? 'Fatura no: <strong>' . e($inv['number']) . '</strong> · ' : '')
                    . '<a href="' . e($url) . '" style="color:var(--action);font-weight:600" target="_blank" rel="noopener">Faturayı indir (PDF)</a></p></section>';
            }
            return $boxes;
        });
        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            if (setting('invoice.active') !== '1') {
                return $cards;
            }
            $failed = (int) $app->db()->value("SELECT COUNT(DISTINCT i.order_id) FROM invoices i WHERE i.status = 'failed'
                AND NOT EXISTS (SELECT 1 FROM invoices x WHERE x.order_id = i.order_id AND x.status = 'issued')");
            if ($failed) {
                $cards[] = ['label' => 'Kesilemeyen fatura', 'value' => (string) $failed, 'url' => '/yonetim/e-fatura', 'tone' => 'warn', 'order' => 5];
            }
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/e-fatura', ['auth', 'perm:invoice.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('invoice.index');
            $r->post('/ayarlar', [AdminController::class, 'settings']);
            $r->post('/entegrator/{code}', [AdminController::class, 'save']);
            $r->post('/entegrator/{code}/dene', [AdminController::class, 'test']);
            $r->post('/kes/{id:int}', [AdminController::class, 'issue']);
            $r->post('/yukle/{id:int}', [AdminController::class, 'upload']);
            $r->get('/pdf/{id:int}', [AdminController::class, 'download']);
        });
        // Müşteri: siparişin gizli bağlantısıyla fatura PDF'i (kimlik doğrulaması yok, bağlantı tahmin edilemez)
        $r->get('/siparis/{token}/fatura', function (Request $q) use ($app) {
            $o = $app->container->get('orders')->findByToken((string) $q->param('token'));
            $inv = $o ? $app->container->get('invoices')->forOrder((int) $o['id']) : null;
            $file = $inv ? $app->container->get('invoices')->pdfFile($inv) : null;
            if (!$file) {
                return new Response('Fatura bulunamadı.', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
            }
            return self::pdfResponse($file, 'fatura-' . ($inv['number'] ?: $o['number']) . '.pdf');
        })->middleware('throttle:60,60');
    }

    public static function pdfResponse(string $file, string $name): Response
    {
        return new Response((string) file_get_contents($file), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $name) . '"', 'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store']);
    }

    public function adminMenu(): array
    {
        return [['label' => 'E-fatura', 'url' => '/yonetim/e-fatura', 'icon' => 'file', 'permission' => 'invoice.manage', 'order' => 14, 'group' => 'Entegrasyonlar']];
    }
}
