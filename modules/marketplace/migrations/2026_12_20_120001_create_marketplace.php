<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('mp_listings', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 20);
            $t->foreignId('product_id');
            $t->foreignId('variant_id');
            $t->string('barcode', 60);
            $t->string('remote_id', 120);
            $t->boolean('active')->default(1);
            $t->boolean('dirty')->default(1);              // gönderilmeyi bekleyen fiyat/stok değişikliği
            $t->string('status', 12)->default('linked');   // linked | synced | error
            $t->decimal('last_price');
            $t->integer('last_stock');
            $t->text('error');
            $t->dateTime('last_sync_at')->nullable();
            $t->timestamps();
            $t->addIndex(['channel', 'product_id', 'variant_id'], true, 'mp_listings_uq');
            $t->addIndex(['channel', 'dirty']);
        });
        $schema->create('mp_orders', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 20);
            $t->string('remote_id', 120);                  // pazaryerinin paket/sipariş numarası
            $t->string('remote_number', 120);
            $t->foreignId('order_id');
            $t->string('remote_status', 30);
            $t->timestamps();
            $t->addIndex(['channel', 'remote_id'], true, 'mp_orders_uq');
        });
        $schema->create('mp_logs', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 20);
            $t->string('kind', 20);                        // stock | orders | products | test
            $t->boolean('ok');
            $t->text('message');
            $t->dateTime('created_at')->nullable();
        });
        if (!$schema->hasColumn('orders', 'channel')) {
            $schema->addColumn('orders', function (Blueprint $t) {
                $t->string('channel', 20)->default('site');
            });
        }
    },
    'down' => function (Schema $schema) {
        foreach (['mp_logs', 'mp_orders', 'mp_listings'] as $t) {
            $schema->drop($t);
        }
    },
];
