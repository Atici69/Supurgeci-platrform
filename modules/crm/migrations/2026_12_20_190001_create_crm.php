<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('crm_campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->string('channel', 10);                    // email | sms
            $t->string('segment', 30);
            $t->string('subject', 190);
            $t->longText('body');
            $t->string('status', 16)->default('draft');   // draft | sending | sent | waiting_provider
            $t->integer('total');
            $t->integer('sent');
            $t->integer('skipped');                       // izni olmayan / geçersiz
            $t->integer('failed');
            $t->dateTime('started_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->foreignId('user_id');
            $t->timestamps();
        });
        $schema->create('crm_campaign_recipients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id');
            $t->foreignId('customer_id');
            $t->string('recipient', 190);
            $t->string('status', 16)->default('queued');  // queued | sent | skipped | failed
            $t->string('error', 190);
            $t->timestamps();
        });
        $schema->create('couriers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('phone', 30);
            $t->string('token', 64)->unique();
            $t->boolean('active')->default(1);
            $t->timestamps();
        });
        $schema->create('product_fields', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->string('label', 120);
            $t->string('type', 10)->default('text');      // text | file
            $t->boolean('required');
            $t->integer('max_length')->default(200);
            $t->integer('sort');
        });
        foreach (['courier_id' => fn(Blueprint $t) => $t->integer('courier_id'), 'courier_status' => fn(Blueprint $t) => $t->string('courier_status', 16)] as $name => $def) {
            if ($schema->hasColumn('orders', 'id') && !$schema->hasColumn('orders', $name)) {
                $schema->addColumn('orders', $def);
            }
        }
        foreach (['cart_items', 'order_items'] as $table) {
            if ($schema->hasColumn($table, 'id') && !$schema->hasColumn($table, 'custom')) {
                $schema->addColumn($table, fn(Blueprint $t) => $t->text('custom'));
            }
        }
    },
    'down' => function (Schema $schema) {
        foreach (['product_fields', 'couriers', 'crm_campaign_recipients', 'crm_campaigns'] as $t) {
            $schema->drop($t);
        }
    },
];
