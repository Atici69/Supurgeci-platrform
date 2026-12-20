<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;
use Sp\Modules\Importer\Importer;

/** Aktarımdan bozuk gelmiş marka, kategori ve ürün adlarını düzeltir ("Hikıng" → "Hiking"). Adres (slug) değişmez. */
return [
    'up' => function (Schema $schema) {
        $db = $schema->db();
        foreach (['brands', 'categories', 'products'] as $table) {
            if (!$schema->hasTable($table)) {
                continue;
            }
            foreach ($db->all("SELECT id, name FROM $table WHERE name LIKE ?", ['%ıng%']) as $row) {
                $clean = Importer::cleanName((string) $row['name']);
                if ($clean !== $row['name']) {
                    $db->update($table, ['name' => $clean], ['id' => (int) $row['id']]);
                }
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
