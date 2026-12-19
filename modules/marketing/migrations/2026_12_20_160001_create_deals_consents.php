<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('deals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->decimal('deal_price');
            $t->decimal('original_price');                // fırsat başlarken ürünün fiyatı
            $t->decimal('original_compare');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->integer('stock_limit');                   // 0: ürün stoğu kadar
            $t->integer('sold');
            $t->string('status', 16)->default('scheduled'); // scheduled | running | ended | cancelled
            $t->string('end_reason', 30);
            $t->string('title', 120);
            $t->timestamps();
        });
        $schema->create('consents', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 10);                    // email | sms | call
            $t->string('recipient', 190)->index();        // e-posta (küçük harf) veya +90 ile telefon
            $t->string('status', 10);                     // ON | OFF
            $t->string('source', 30);                     // uyelik | siparis | bulten | hesap | panel | iys
            $t->string('ip', 45);
            $t->dateTime('given_at');
            $t->string('iys_status', 16)->default('pending'); // pending | sent | error | skipped
            $t->string('iys_error', 255);
            $t->timestamps();
        });
        $schema->create('consent_logs', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 10);
            $t->string('recipient', 190)->index();
            $t->string('status', 10);
            $t->string('source', 30);
            $t->string('ip', 45);
            $t->timestamps();
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('consent_logs');
        $schema->drop('consents');
        $schema->drop('deals');
    },
];
