<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

// Kâr-zarar için sipariş anındaki alış maliyeti (sonradan ürün maliyeti değişse de sipariş doğru kalır)
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('order_items', 'unit_cost')) {
            $schema->addColumn('order_items', fn(Blueprint $t) => $t->decimal('unit_cost'));
        }
    },
    'down' => function (Schema $schema) {
    },
];
