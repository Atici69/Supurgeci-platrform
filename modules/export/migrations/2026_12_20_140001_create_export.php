<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('product_export', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->unique();
            $t->string('hs_code', 20);                  // GTİP (12 hane) / HS kodu
            $t->string('origin', 2)->default('TR');     // menşe ülke (ISO 2)
            $t->decimal('net_weight', 8, 3);            // kg
            $t->decimal('length', 8, 1);                // cm
            $t->decimal('width', 8, 1);
            $t->decimal('height', 8, 1);
            $t->string('battery', 20)->default('none'); // none | li_ion_in | li_ion_alone | li_metal
            $t->boolean('exportable')->default(1);
            $t->string('name_en', 255);
            $t->longText('description_en');
            $t->dateTime('updated_at')->nullable();
        });
        $schema->create('export_zones', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->text('countries');                      // ISO 2 kodları, virgülle
            $t->string('currency', 3)->default('EUR');
            $t->longText('rates');                      // JSON: [{"max_kg": 1, "price": 12.5}, …]
            $t->string('carrier', 40);
            $t->integer('days_min');
            $t->integer('days_max');
            $t->boolean('active')->default(1);
            $t->integer('sort');
            $t->timestamps();
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('export_zones');
        $schema->drop('product_export');
    },
];
