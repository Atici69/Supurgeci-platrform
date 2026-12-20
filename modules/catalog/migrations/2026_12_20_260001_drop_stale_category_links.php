<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

/**
 * Aktarılan ürünlerde ana kategori ek kategori olarak da yazılıyordu. Ürün başka kategoriye taşınınca bu eski
 * bağlantı kalıyor ve ürün eski kategoride de görünüyordu. Aktarımla gelen ürünlerde ana kategoriden farklı
 * bağlantılar kaldırılır.
 */
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasTable('product_categories') || !$schema->hasColumn('products', 'supplier_id')) {
            return;
        }
        $db = $schema->db();
        $rows = $db->all('SELECT pc.product_id, pc.category_id FROM product_categories pc JOIN products p ON p.id = pc.product_id
            WHERE p.supplier_id > 0 AND pc.category_id <> p.category_id');
        foreach ($rows as $r) {
            $db->query('DELETE FROM product_categories WHERE product_id = ? AND category_id = ?', [(int) $r['product_id'], (int) $r['category_id']]);
        }
    },
    'down' => function (Schema $schema) {
    },
];
