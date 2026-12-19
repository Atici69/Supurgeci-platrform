<?php
declare(strict_types=1);

namespace Sp\Tests\Support;

use Sp\Core\App;
use Sp\Modules\Shipping\Provider;

/** Testler için sahte kargo firması */
final class FakeCarrier implements Provider
{
    public static string $trackStatus = 'in_transit';
    public static bool $fail = false;

    public function code(): string { return 'fake'; }
    public function label(): string { return 'Test Kargo'; }
    public function fields(): array { return [['key' => 'api_key', 'label' => 'Anahtar', 'type' => 'text'], ['key' => 'secret', 'label' => 'Şifre', 'type' => 'secret']]; }
    public function ready(): bool { return true; }

    public function createShipment(App $app, array $order, array $config): array
    {
        if (self::$fail) {
            return ['ok' => false, 'message' => 'Adres eksik'];
        }
        return ['ok' => true, 'tracking_number' => 'TK' . $order['id'] . '-' . $config['api_key'] . '-' . $config['secret'], 'reference' => 'R' . $order['id']];
    }

    public function track(App $app, array $shipment, array $config): array
    {
        return ['ok' => true, 'status' => self::$trackStatus, 'event' => 'Şubede'];
    }

    public function test(App $app, array $config): array
    {
        return ['ok' => $config['api_key'] !== '', 'message' => $config['api_key'] !== '' ? 'Bağlantı başarılı' : 'Anahtar eksik'];
    }
}
