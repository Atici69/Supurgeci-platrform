<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/** Aktarım kaynağı okuyucusu: her ürün düz bir dizi (alan yolu => değer ya da değer listesi) olarak döner. */
interface Source
{
    /** Toplam ürün sayısı (bilinmiyorsa tahmin) */
    public function count(): int;

    /** @return \Generator<int, array<string, string|list<string>>> */
    public function items(int $offset = 0, int $limit = PHP_INT_MAX): \Generator;
}
