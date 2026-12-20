<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('sliders', 'mobile_auto')) {
            // 1: mobil görsel masaüstü görselinden kendiliğinden hazırlandı (masaüstü değişince yenilenir)
            $schema->addColumn('sliders', fn(Blueprint $t) => $t->boolean('mobile_auto'));
        }
    },
    'down' => function (Schema $schema) {
    },
];
