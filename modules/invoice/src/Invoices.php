<?php
declare(strict_types=1);

namespace Sp\Modules\Invoice;

use Sp\Core\App;
use Sp\Core\Queue\JobResult;
use Sp\Modules\Invoice\Providers\IntegratorApi;

/** Sipariş faturaları: entegratörle otomatik kesim ya da entegratör panelinden kesilen PDF'in siparişe eklenmesi. */
final class Invoices
{
    private ?array $providers = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, Provider> */
    public function providers(): array
    {
        if ($this->providers === null) {
            $list = [];
            foreach (array_keys(IntegratorApi::LIST) as $code) {
                $list[$code] = new IntegratorApi($code);
            }
            foreach ((array) $this->app->events()->filter('invoice.providers', []) as $p) {
                if ($p instanceof Provider) {
                    $list[$p->code()] = $p;
                }
            }
            $this->providers = $list;
        }
        return $this->providers;
    }

    public function provider(string $code): ?Provider
    {
        return $this->providers()[$code] ?? null;
    }

    /** @return array<string, string> */
    public function config(string $code): array
    {
        $p = $this->provider($code);
        $out = [];
        foreach ($p ? $p->fields() : [] as $f) {
            $k = "invoice.api.$code." . $f['key'];
            $out[$f['key']] = $f['type'] === 'secret' ? $this->app->settings()->secret($k) : setting($k);
        }
        return $out;
    }

    /** Kullanımdaki entegratör (yalnızca bir tane açık olur) */
    public function current(): ?Provider
    {
        $code = setting('invoice.provider');
        return $code !== '' ? $this->provider($code) : null;
    }

    public function dir(): string
    {
        $dir = (string) ($this->app->container->get('config')->get('paths.invoices') ?: $this->app->path('storage/invoices'));
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
            file_put_contents("$dir/.htaccess", "Require all denied\n");
        }
        return $dir;
    }

    /** @return array<string, mixed>|null siparişin geçerli faturası */
    public function forOrder(int $orderId): ?array
    {
        return $this->app->db()->first("SELECT * FROM invoices WHERE order_id = ? AND status = 'issued' ORDER BY id DESC LIMIT 1", [$orderId]);
    }

    public function data(int $orderId): ?array
    {
        $o = $this->app->container->get('orders')->find($orderId);
        if (!$o) {
            return null;
        }
        $items = $this->app->db()->all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]);
        return InvoiceData::fromOrder($o, $items, (int) setting('invoice.shipping_vat', '20'));
    }

    public function queueIssue(int $orderId): void
    {
        $this->app->queue()->push('invoice.issue', ['order_id' => $orderId], 0, 'invoice.issue.' . $orderId, 4);
    }

    /** @return string|null hata */
    public function issue(int $orderId): ?string
    {
        $o = $this->app->container->get('orders')->find($orderId);
        if (!$o) {
            return 'Sipariş bulunamadı.';
        }
        if ($o['payment_status'] !== 'paid') {
            return 'Ödemesi alınmamış siparişe fatura kesilmez.';
        }
        if ($this->forOrder($orderId)) {
            return 'Bu siparişin faturası zaten kesildi.';
        }
        $p = $this->current();
        if (!$p || setting('invoice.active') !== '1') {
            return 'E-fatura entegratörü açık değil.';
        }
        $db = $this->app->db();
        $data = $this->data($orderId);
        $now = $db->now();
        $id = $db->insert('invoices', ['order_id' => $orderId, 'provider' => $p->code(), 'kind' => $data['kind'] === 'e-arsiv' ? 'e-arsiv' : 'e-fatura',
            'status' => 'pending', 'number' => '', 'uuid' => '', 'pdf_path' => '', 'pdf_url' => '', 'total' => $data['grand_total'], 'currency' => $data['currency'],
            'error' => '', 'attempts' => 1, 'created_at' => $now, 'updated_at' => $now]);
        try {
            $r = $p->issue($this->app, $data, $this->config($p->code()));
        } catch (\Throwable $e) {
            $r = ['ok' => false, 'message' => $e->getMessage()];
        }
        if (empty($r['ok'])) {
            $msg = (string) ($r['message'] ?? 'Entegratör faturayı kesmedi.');
            $db->update('invoices', ['status' => 'failed', 'error' => mb_substr($msg, 0, 1000), 'updated_at' => $db->now()], ['id' => $id]);
            $this->app->logger()->log('warning', 'Fatura kesilemedi: ' . $msg, ['order' => $o['number']], 'invoice');
            return $msg;
        }
        $path = '';
        if (!empty($r['pdf']) && str_starts_with((string) $r['pdf'], '%PDF')) {
            $path = 'fatura-' . $o['number'] . '-' . bin2hex(random_bytes(4)) . '.pdf';
            file_put_contents($this->dir() . '/' . $path, (string) $r['pdf']);
        }
        $db->update('invoices', ['status' => 'issued', 'number' => mb_substr((string) ($r['number'] ?? ''), 0, 40), 'uuid' => mb_substr((string) ($r['uuid'] ?? ''), 0, 64),
            'pdf_path' => $path, 'pdf_url' => str_starts_with((string) ($r['pdf_url'] ?? ''), 'https://') ? mb_substr((string) $r['pdf_url'], 0, 500) : '',
            'issued_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        $this->notify($orderId);
        return null;
    }

    public function issueJob(array $payload): JobResult
    {
        return JobResult::done($this->issue((int) ($payload['order_id'] ?? 0)) ?? 'Fatura kesildi');
    }

    /** Entegratör panelinden kesilmiş faturanın PDF'ini siparişe ekler. @return string|null hata */
    public function attach(int $orderId, string $tmpPath, string $number = ''): ?string
    {
        $o = $this->app->container->get('orders')->find($orderId);
        if (!$o) {
            return 'Sipariş bulunamadı.';
        }
        $head = (string) file_get_contents($tmpPath, false, null, 0, 5);
        $size = (int) filesize($tmpPath);
        if ($head !== '%PDF-' || $size <= 0 || $size > 5 * 1024 * 1024) {
            return 'Yalnızca 5 MB\'a kadar PDF yüklenebilir.';
        }
        $db = $this->app->db();
        $path = 'fatura-' . $o['number'] . '-' . bin2hex(random_bytes(4)) . '.pdf';
        if (!copy($tmpPath, $this->dir() . '/' . $path)) {
            return 'Dosya kaydedilemedi.';
        }
        // eskisini iptal say
        $db->query("UPDATE invoices SET status = 'cancelled', updated_at = ? WHERE order_id = ? AND status = 'issued'", [$db->now(), $orderId]);
        $now = $db->now();
        $db->insert('invoices', ['order_id' => $orderId, 'provider' => 'manual', 'kind' => 'e-arsiv', 'status' => 'issued', 'number' => mb_substr(trim($number), 0, 40),
            'uuid' => '', 'pdf_path' => $path, 'pdf_url' => '', 'total' => (float) $o['grand_total'], 'currency' => (string) $o['currency'], 'error' => '',
            'attempts' => 0, 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->notify($orderId);
        return null;
    }

    /** Müşteriye faturasının hazır olduğunu bildirir (PDF siparişin gizli bağlantısından indirilir). */
    private function notify(int $orderId): void
    {
        if (setting('invoice.notify', '1') !== '1') {
            return;
        }
        $o = $this->app->container->get('orders')->find($orderId);
        $inv = $this->forOrder($orderId);
        if (!$o || !$inv || ($inv['pdf_path'] === '' && $inv['pdf_url'] === '')) {
            return;
        }
        try {
            $view = $this->app->view();
            $subject = 'Faturanız hazır: ' . $o['number'];
            $body = $view->render('invoice::mail/invoice', ['o' => $o, 'inv' => $inv]);
            $html = $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]);
            $this->app->mailer()->send((string) $o['email'], $subject . ' | ' . setting('site.name', 'Süpürgeci'), $html, setting('site.email'));
        } catch (\Throwable $e) {
            $this->app->logger()->log('error', 'Fatura e-postası gönderilemedi: ' . $e->getMessage(), ['order' => $o['number']], 'invoice');
        }
    }

    /** @return string|null PDF dosya yolu */
    public function pdfFile(array $inv): ?string
    {
        if ($inv['pdf_path'] === '') {
            return null;
        }
        $f = $this->dir() . '/' . basename((string) $inv['pdf_path']);
        return is_file($f) ? $f : null;
    }
}
