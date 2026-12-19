<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace;

/** Buybox bilgisi verebilen pazaryeri bağlantısı */
interface BuyboxCapable
{
    /** @param list<string> $barcodes en fazla 10 @return array<string, array{order: int, price: float, second?: float, multiple?: bool}> */
    public function buybox(array $config, array $barcodes): array;
}
