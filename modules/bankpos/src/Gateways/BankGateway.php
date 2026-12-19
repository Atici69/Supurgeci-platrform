<?php
declare(strict_types=1);

namespace Sp\Modules\Bankpos\Gateways;

use Sp\Core\App;
use Sp\Modules\Bankpos\Banks;
use Sp\Modules\Shop\Payment\Gateway;

/** Ortak banka ağ geçidi: ödeme yöntemi kodu bank_{kod}, ayarlar pay.bank.{kod}.* */
abstract class BankGateway implements Gateway
{
    public function __construct(protected string $bank, protected string $name)
    {
    }

    public function bank(): string { return $this->bank; }
    public function name(): string { return $this->name; }
    public function code(): string { return 'bank_' . $this->bank; }
    public function online(): bool { return true; }
    public function fee(App $app, float $total): float { return 0.0; }
    /** Bağlantı kodu hazır mı (false: bilgiler saklanır, ödeme seçeneği olarak gösterilmez) */
    public function ready(): bool { return true; }
    public function infrastructure(): string { return ''; }

    /** Panel alanları: [key, label, type (text|secret|url), default?, help?] */
    abstract public function fields(): array;
    /** Bu bankanın gerekli alanları dolu mu */
    abstract protected function configured(array $cfg): bool;

    public function label(): string
    {
        return setting('pay.bank.' . $this->bank . '.label') ?: 'Kredi / banka kartı (' . $this->name . ')';
    }

    public function description(): string
    {
        return 'Kartınızla ' . $this->name . ' güvenli ödeme sayfasında 3D Secure ödeme. Taksit seçeneği bir sonraki adımda.';
    }

    public function enabled(App $app): bool
    {
        if (!$this->ready() || !$app->settings()->bool('pay.bank.' . $this->bank . '.active')) {
            return false;
        }
        return $this->configured(Banks::config($app, $this));
    }

    protected function cfg(App $app): array
    {
        return Banks::config($app, $this);
    }

    protected function testMode(App $app): bool
    {
        return $app->settings()->bool('pay.bank.' . $this->bank . '.test_mode');
    }
}
