<?php
declare(strict_types=1);

namespace Sp\Modules\Invoice;

use Sp\Core\App;

/** E-fatura / e-arşiv entegratörü. Yeni entegratör 'invoice.providers' kancasıyla eklenir. */
interface Provider
{
    public function code(): string;

    public function label(): string;

    /** @return list<array{key: string, label: string, type: string, help?: string}> */
    public function fields(): array;

    /** Bağlantı kodu tamamlanmış mı */
    public function ready(): bool;

    /**
     * Faturayı keser.
     * @param array<string, mixed> $data InvoiceData::fromOrder() çıktısı
     * @return array{ok: bool, number?: string, uuid?: string, pdf?: string, pdf_url?: string, message?: string} pdf: PDF içeriği (ikili)
     */
    public function issue(App $app, array $data, array $config): array;

    /** @return array{ok: bool, message: string} */
    public function test(App $app, array $config): array;
}
