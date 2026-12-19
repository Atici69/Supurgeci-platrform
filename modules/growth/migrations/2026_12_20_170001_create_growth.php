<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        // satıcıya sor
        $schema->create('product_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->foreignId('customer_id');
            $t->string('name', 80);
            $t->string('email', 190);
            $t->text('question');
            $t->text('answer');
            $t->boolean('public')->default(1);            // cevaplanınca ürün sayfasında görünsün
            $t->string('status', 16)->default('new');     // new | answered | hidden
            $t->string('ip', 45);
            $t->dateTime('answered_at')->nullable();
            $t->timestamps();
        });
        // takım (set) ürünler
        $schema->create('bundles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->decimal('discount_percent', 5, 2);
            $t->boolean('active')->default(1);
            $t->timestamps();
        });
        $schema->create('bundle_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bundle_id');
            $t->foreignId('product_id');
            $t->integer('qty')->default(1);
            $t->integer('sort');
        });
        // koleksiyonlar
        $schema->create('collections', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->string('slug', 190)->unique();
            $t->text('description');
            $t->boolean('active')->default(1);
            $t->integer('sort');
            $t->timestamps();
        });
        $schema->create('collection_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('collection_id');
            $t->foreignId('product_id');
            $t->integer('sort');
        });
        // satış ortaklığı (affiliate)
        $schema->create('affiliates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('email', 190);
            $t->string('code', 40)->unique();
            $t->string('token', 64)->unique();            // ortağın kendi rapor sayfası için
            $t->decimal('commission_percent', 5, 2);
            $t->integer('cookie_days')->default(30);
            $t->text('note');
            $t->boolean('active')->default(1);
            $t->integer('clicks');
            $t->timestamps();
        });
        $schema->create('affiliate_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('affiliate_id');
            $t->foreignId('order_id');
            $t->decimal('base_amount');                   // komisyonun hesaplandığı tutar (KDV ve kargo hariç)
            $t->decimal('commission');
            $t->string('status', 16)->default('pending'); // pending | approved | paid | cancelled
            $t->timestamps();
        });
        // panelden silinen ürünlerin çöp kutusu
        $schema->create('product_trash', function (Blueprint $t) {
            $t->id();
            $t->integer('product_id');
            $t->string('name', 255);
            $t->string('sku', 80);
            $t->longText('snapshot');                     // JSON: ürün ve bağlı satırların tam kopyası
            $t->foreignId('user_id');
            $t->timestamps();
        });
        // süreli pop-up
        $schema->create('popups', function (Blueprint $t) {
            $t->id();
            $t->string('title', 160);
            $t->text('body');
            $t->string('image', 255);
            $t->string('button_text', 60);
            $t->string('button_url', 255);
            $t->string('pages', 20)->default('all');      // all | home | product | cart
            $t->integer('delay_seconds')->default(5);
            $t->string('frequency', 16)->default('day');  // once | day | session
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->boolean('active')->default(1);
            $t->integer('views');
            $t->timestamps();
        });
        // iade kargo kodu
        foreach (['return_code' => fn(Blueprint $t) => $t->string('return_code', 80), 'return_carrier' => fn(Blueprint $t) => $t->string('return_carrier', 30)] as $name => $def) {
            if ($schema->hasColumn('return_requests', 'id') && !$schema->hasColumn('return_requests', $name)) {
                $schema->addColumn('return_requests', $def);
            }
        }
        // sadakat: doğum günü bonusu için
        foreach (['birth_date' => fn(Blueprint $t) => $t->date('birth_date')->nullable(), 'birthday_bonus_year' => fn(Blueprint $t) => $t->integer('birthday_bonus_year')] as $name => $def) {
            if ($schema->hasColumn('customers', 'id') && !$schema->hasColumn('customers', $name)) {
                $schema->addColumn('customers', $def);
            }
        }
    },
    'down' => function (Schema $schema) {
        foreach (['popups', 'product_trash', 'affiliate_orders', 'affiliates', 'collection_products', 'collections', 'bundle_items', 'bundles', 'product_questions'] as $t) {
            $schema->drop($t);
        }
    },
];
