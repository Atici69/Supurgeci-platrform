<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id');
            $t->string('provider', 30);
            $t->string('kind', 12);                    // e-arsiv | e-fatura
            $t->string('status', 12)->default('pending');   // pending | issued | failed | cancelled
            $t->string('number', 40);                   // GİB fatura no (ör. SPG2026000000001)
            $t->string('uuid', 64);                     // ETTN
            $t->string('pdf_path', 255);                // storage/invoices altındaki kopya
            $t->string('pdf_url', 500);
            $t->decimal('total');
            $t->string('currency', 3)->default('TRY');
            $t->text('error');
            $t->integer('attempts');
            $t->dateTime('issued_at')->nullable();
            $t->timestamps();
            $t->addIndex(['order_id', 'status']);
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('invoices');
    },
];
