<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

return [
    // Hızlı formdaki 8 eksiklik kutucuğu (Yakup 2026-12-21): her biri 2 puan düşürür; eski kutu/fatura gibi artı seçenekler 0.
    // Panelde kayıtlı ayar varsa bu puanlar yazılır; diğer ayarlar korunur.
    'up' => function (Schema $schema) {
        $db = $schema->db();
        $v = $db->value("SELECT v FROM settings WHERE k = 'buyback.policy'");
        if ($v === null || $v === false || $v === '') {
            return;
        }
        $p = json_decode((string) $v, true) ?: [];
        $set = ['no_box' => -2, 'no_invoice' => -2, 'battery_weak' => -2, 'water_tank' => -2, 'dust_bin' => -2, 'no_station' => -2, 'damaged' => -2, 'parts_faulty' => -2,
            'box' => 0, 'invoice' => 0, 'warranty' => 0, 'accessories' => 0];
        foreach ($set as $code => $pts) {
            $p['options'][$code]['points'] = $pts;
        }
        $db->update('settings', ['v' => json_encode($p, JSON_UNESCAPED_UNICODE)], ['k' => 'buyback.policy']);
    },
    'down' => function (Schema $schema) {
    },
];
