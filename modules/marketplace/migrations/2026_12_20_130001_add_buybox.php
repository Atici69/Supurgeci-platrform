<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $cols = [
            'buybox_order' => fn(Blueprint $t) => $t->integer('buybox_order'),          // 1: buybox bizde, 0: bilinmiyor
            'buybox_price' => fn(Blueprint $t) => $t->decimal('buybox_price'),
            'buybox_second' => fn(Blueprint $t) => $t->decimal('buybox_second'),
            'buybox_multi' => fn(Blueprint $t) => $t->boolean('buybox_multi'),
            'buybox_checked_at' => fn(Blueprint $t) => $t->dateTime('buybox_checked_at')->nullable(),
            'buybox_lost_at' => fn(Blueprint $t) => $t->dateTime('buybox_lost_at')->nullable(),
            'auto_price' => fn(Blueprint $t) => $t->boolean('auto_price'),              // buybox için otomatik fiyat
            'min_price' => fn(Blueprint $t) => $t->decimal('min_price'),                // elle en düşük fiyat (0: hesapla)
            'override_price' => fn(Blueprint $t) => $t->decimal('override_price'),      // buybox kuralının belirlediği fiyat (0: normal fiyat)
        ];
        foreach ($cols as $name => $def) {
            if (!$schema->hasColumn('mp_listings', $name)) {
                $schema->addColumn('mp_listings', $def);
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
