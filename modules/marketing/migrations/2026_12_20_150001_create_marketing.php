<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('type', 16)->default('percent');   // percent | fixed | free_shipping
            $t->decimal('value');
            $t->decimal('min_total');
            $t->decimal('max_discount');                  // 0: sınırsız
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->integer('usage_limit');                   // 0: sınırsız
            $t->integer('per_customer');                  // 0: sınırsız
            $t->integer('used_count');
            $t->boolean('first_order_only');
            $t->text('category_ids');                     // virgülle, boş: tümü
            $t->text('brand_ids');
            $t->string('note', 190);
            $t->boolean('active')->default(1);
            $t->timestamps();
        });
        $schema->create('coupon_uses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('coupon_id');
            $t->foreignId('order_id');
            $t->foreignId('customer_id');
            $t->string('email', 190);
            $t->decimal('amount');
            $t->dateTime('created_at')->nullable();
        });
        $schema->create('product_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->foreignId('customer_id');
            $t->string('name', 120);
            $t->integer('rating');
            $t->string('title', 150);
            $t->text('body');
            $t->string('status', 12)->default('pending');  // pending | approved | rejected
            $t->boolean('verified');                       // ürünü satın almış müşteri
            $t->text('reply');
            $t->string('ip', 45);
            $t->timestamps();
            $t->addIndex(['product_id', 'status']);
        });
        $schema->create('product_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->string('email', 190);
            $t->string('type', 8);                         // stock | price
            $t->decimal('price_at');                       // kayıt anındaki fiyat
            $t->string('token', 40);
            $t->dateTime('notified_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->addIndex(['product_id', 'type']);
        });
    },
    'down' => function (Schema $schema) {
        foreach (['product_alerts', 'product_reviews', 'coupon_uses', 'coupons'] as $t) {
            $schema->drop($t);
        }
    },
];
