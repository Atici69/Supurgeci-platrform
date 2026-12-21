<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

return [
    // Ana sayfa ürün vitrini (sekmeli olan) 10'dan 20 ürüne; panelden yine değiştirilebilir.
    'up' => function (Schema $schema) {
        $db = $schema->db();
        foreach ($db->all("SELECT id, config FROM home_sections WHERE type = 'products'") as $s) {
            $cfg = json_decode((string) $s['config'], true) ?: [];
            if (!empty($cfg['tabs']) && (int) ($cfg['limit'] ?? 10) < 20) {
                $cfg['limit'] = 20;
                $db->update('home_sections', ['config' => json_encode($cfg, JSON_UNESCAPED_UNICODE)], ['id' => (int) $s['id']]);
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
