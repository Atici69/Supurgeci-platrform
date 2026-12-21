<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

return [
    // Yakup'un yeni fiyat kuralı (2026-12-21): iyi %40, orta %35, kötü %30; aralık üst sınırın 5 puan altından başlar;
    // seçenek etkileri ve yaş indirimi kapalı. Panelde daha önce kaydedilmiş oranlar bu kurala çekilir (dosya ve video sınırları korunur).
    'up' => function (Schema $schema) {
        $db = $schema->db();
        $v = $db->value("SELECT v FROM settings WHERE k = 'buyback.policy'");
        if ($v === null || $v === false || $v === '') {
            return;
        }
        $p = json_decode((string) $v, true) ?: [];
        $p['conditions'] = ['good' => ['percent' => 40], 'fair' => ['percent' => 35], 'poor' => ['percent' => 30]];
        foreach (array_keys((array) ($p['options'] ?? [])) as $code) {
            $p['options'][$code]['points'] = 0;
        }
        $p['range_percent'] = 5;
        $p['age_points_per_year'] = 0;
        $db->update('settings', ['v' => json_encode($p, JSON_UNESCAPED_UNICODE)], ['k' => 'buyback.policy']);
    },
    'down' => function (Schema $schema) {
    },
];
