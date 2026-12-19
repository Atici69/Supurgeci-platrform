<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Modules\Shop\Payment\Gateway;

/** Ödeme yöntemi kaydı. */
final class Payments
{
    /** @var array<string, Gateway>|null */
    private ?array $all = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, Gateway> */
    public function all(): array
    {
        if ($this->all === null) {
            $list = (array) $this->app->events()->filter('shop.payment_gateways', []);
            $this->all = [];
            foreach ($list as $g) {
                if ($g instanceof Gateway) {
                    $this->all[$g->code()] = $g;
                }
            }
            // sıralama: ayarlardaki sıra (ör. "iyzico,paytr")
            $order = array_flip(array_map('trim', explode(',', setting('pay.order', 'iyzico,paytr'))));
            uksort($this->all, fn($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
        }
        return $this->all;
    }

    /** @return array<string, Gateway> */
    public function enabled(): array
    {
        return array_filter($this->all(), fn(Gateway $g) => $g->enabled($this->app));
    }

    public function get(string $code): ?Gateway
    {
        return $this->all()[$code] ?? null;
    }
}
