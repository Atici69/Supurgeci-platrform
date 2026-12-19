<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('shipments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id');
            $t->string('carrier', 40);
            $t->string('status', 16)->default('pending');   // pending | created | in_transit | delivered | returned | failed | cancelled
            $t->string('tracking_number', 80);
            $t->string('reference', 120);                    // firmanın gönderi/kayıt numarası
            $t->string('label_url', 500);
            $t->string('last_event', 255);
            $t->text('error');
            $t->integer('attempts');
            $t->dateTime('last_checked_at')->nullable();
            $t->timestamps();
            $t->addIndex(['status', 'carrier']);
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('shipments');
    },
];
