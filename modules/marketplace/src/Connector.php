<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace;

/**
 * Pazaryeri bağlantısı. Siparişler ve ürünler ortak bir biçime çevrilir; böylece sitenin geri kalanı pazaryerini bilmez.
 *
 * Sipariş biçimi: ['remote_id', 'number', 'status' (new|cancelled|shipped|delivered|returned), 'date' (Y-m-d H:i:s), 'total',
 *   'customer' => ['name', 'email', 'phone'], 'shipping' => adres, 'billing' => adres (+ company, tax_number, tax_office),
 *   'lines' => [['barcode', 'sku', 'name', 'qty', 'unit_price', 'vat_rate']], 'carrier', 'tracking_number']
 * Ürün biçimi (siteye aktarım): düz dizi — barcode, sku, name, description, price, list_price, stock, brand, category, images (liste), vat
 */
interface Connector
{
    public function code(): string;

    public function label(): string;

    /** @return list<array{key: string, label: string, type: string, help?: string}> */
    public function fields(): array;

    /** ready: belgeye göre yazıldı ve denendi · untested: belgeye göre yazıldı, canlı hesapla denenecek · pending: teknik belge bekleniyor */
    public function status(): string;

    /** Varsayılan komisyon oranı (%), kâr-zarar için; panelden değiştirilebilir */
    public function defaultCommission(): float;

    /** @return array{ok: bool, message: string} */
    public function test(array $config): array;

    /**
     * @param list<array{barcode: string, price: float, list_price: float, stock: int}> $items
     * @return array{ok: bool, ref?: string, message?: string, errors?: array<string, string>} errors: barkod => hata
     */
    public function pushPriceStock(array $config, array $items): array;

    /** @return array{ok: bool, orders?: list<array<string, mixed>>, message?: string} $since: unix zaman */
    public function fetchOrders(array $config, int $since): array;

    /** @return array{ok: bool, items?: list<array<string, mixed>>, next?: string|null, message?: string} */
    public function fetchProducts(array $config, string $cursor = ''): array;
}
