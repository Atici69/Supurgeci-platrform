<?php
declare(strict_types=1);

namespace Sp\Tests\Support;

use Sp\Core\App;
use Sp\Modules\Invoice\Provider;

final class FakeIntegrator implements Provider
{
    public static array $last = [];

    public function code(): string { return 'fakeinv'; }
    public function label(): string { return 'Test Entegratör'; }
    public function fields(): array { return [['key' => 'api_key', 'label' => 'Anahtar', 'type' => 'secret']]; }
    public function ready(): bool { return true; }

    public function issue(App $app, array $data, array $config): array
    {
        self::$last = $data;
        return ['ok' => true, 'number' => 'SPG2026000000001', 'uuid' => 'ettn-1', 'pdf' => "%PDF-1.4\n% test " . $config['api_key']];
    }

    public function test(App $app, array $config): array
    {
        return ['ok' => true, 'message' => 'ok'];
    }
}
