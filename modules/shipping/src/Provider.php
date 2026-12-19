<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping;

use Sp\Core\App;

/**
 * Kargo firması API bağlantısı. Yeni firma eklemek için bu arayüzü uygulayan sınıfı
 * 'shipping.providers' kancasıyla kaydetmek yeterli; panel alanları fields()'tan otomatik oluşur.
 */
interface Provider
{
    public function code(): string;

    public function label(): string;

    /** Panelde istenecek bağlantı bilgileri. @return list<array{key: string, label: string, type: string, help?: string}> type: text|secret|bool */
    public function fields(): array;

    /** Bağlantı kodu yazılmış ve denenmiş mi (false ise panelde "teknik belge bekleniyor" görünür) */
    public function ready(): bool;

    /**
     * Gönderi oluşturur.
     * @param array<string, mixed> $order Orders::find() çıktısı
     * @param array<string, string> $config panelde girilen bilgiler
     * @return array{ok: bool, tracking_number?: string, reference?: string, label_url?: string, message?: string}
     */
    public function createShipment(App $app, array $order, array $config): array;

    /**
     * Gönderinin son durumunu sorgular.
     * @param array<string, mixed> $shipment
     * @return array{ok: bool, status?: string, event?: string, message?: string} status: in_transit|delivered|returned
     */
    public function track(App $app, array $shipment, array $config): array;

    /** Bağlantı bilgilerini dener. @return array{ok: bool, message: string} */
    public function test(App $app, array $config): array;
}
