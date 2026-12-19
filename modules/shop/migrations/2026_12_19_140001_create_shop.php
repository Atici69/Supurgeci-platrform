<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('email', 190)->unique();
            $t->string('password_hash', 255);
            $t->string('first_name', 80);
            $t->string('last_name', 80);
            $t->string('phone', 30);
            $t->boolean('marketing_consent');
            $t->integer('points');                          // Süpürgeci puanı bakiyesi (1 puan = 1 TL)
            $t->boolean('active')->default(1);
            $t->string('reset_token_hash', 64)->index();
            $t->dateTime('reset_expires_at')->nullable();
            $t->dateTime('last_login_at')->nullable();
            $t->integer('legacy_id');
            $t->timestamps();
        });
        $schema->create('customer_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id');
            $t->string('title', 60);
            $t->string('full_name', 160);
            $t->string('phone', 30);
            $t->string('city', 60);
            $t->string('district', 80);
            $t->text('address');
            $t->string('postcode', 10);
            $t->string('invoice_type', 12)->default('individual');   // individual | corporate
            $t->string('company', 190);
            $t->string('tax_office', 120);
            $t->string('tax_number', 20);
            $t->boolean('is_default');
            $t->timestamps();
        });
        $schema->create('customer_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id');
            $t->foreignId('order_id');
            $t->integer('delta');
            $t->string('note', 190);
            $t->dateTime('created_at')->nullable();
        });
        $schema->create('favorites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id');
            $t->foreignId('product_id');
            $t->dateTime('created_at')->nullable();
            $t->addIndex(['customer_id', 'product_id'], true, 'favorites_cp_uq');
        });
        $schema->create('carts', function (Blueprint $t) {
            $t->id();
            $t->string('token', 64)->unique();
            $t->foreignId('customer_id');
            $t->string('coupon_code', 60);
            $t->integer('points_to_use');
            $t->string('email', 190);                       // terk edilen sepet hatırlatması için (onay varsa)
            $t->timestamps();
        });
        $schema->create('cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cart_id');
            $t->foreignId('product_id');
            $t->foreignId('variant_id');
            $t->integer('qty');
            $t->dateTime('created_at')->nullable();
        });
        $schema->create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->string('track_token', 64)->unique();
            $t->foreignId('customer_id');
            $t->string('email', 190)->index();
            $t->string('phone', 30);
            $t->string('customer_name', 160);
            $t->string('status', 20)->default('pending')->index();          // pending | processing | shipped | delivered | completed | cancelled | refunded
            $t->string('payment_status', 20)->default('unpaid');           // unpaid | paid | failed | refunded | partially_refunded
            $t->string('payment_method', 30);
            $t->string('payment_ref', 120);
            $t->text('payment_data');                                      // sağlayıcı yanıtının özeti (kart numarası tutulmaz)
            $t->integer('installments')->default(1);
            $t->string('shipping_method', 40);
            $t->string('carrier', 40);
            $t->string('tracking_number', 80);
            $t->decimal('subtotal');
            $t->decimal('discount_total');
            $t->decimal('shipping_total');
            $t->decimal('fee_total');                                      // kapıda ödeme vb. ek ücret
            $t->decimal('tax_total');                                      // fiyatlara dahil KDV
            $t->decimal('grand_total');
            $t->string('currency', 3)->default('TRY');
            $t->string('coupon_code', 60);
            $t->integer('points_used');
            $t->integer('points_earned');
            $t->text('shipping_address');                                  // JSON
            $t->text('billing_address');                                   // JSON
            $t->text('customer_note');
            $t->text('admin_note');
            $t->string('ip', 45);
            $t->string('user_agent', 255);
            $t->boolean('stock_restored');
            $t->dateTime('paid_at')->nullable();
            $t->dateTime('shipped_at')->nullable();
            $t->dateTime('delivered_at')->nullable();
            $t->dateTime('cancelled_at')->nullable();
            $t->integer('legacy_id');
            $t->timestamps();
        });
        $schema->create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id');
            $t->foreignId('product_id');
            $t->foreignId('variant_id');
            $t->string('sku', 80);
            $t->string('name', 255);
            $t->string('variant_label', 190);
            $t->decimal('unit_price');
            $t->integer('qty');
            $t->integer('vat_rate')->default(20);
            $t->decimal('line_total');
            $t->string('image', 255);
        });
        $schema->create('order_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id');
            $t->string('status', 20);
            $t->text('note');
            $t->boolean('notified');
            $t->foreignId('user_id');
            $t->dateTime('created_at')->nullable();
        });
        $schema->create('return_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id');
            $t->foreignId('order_item_id');
            $t->foreignId('customer_id');
            $t->integer('qty')->default(1);
            $t->string('type', 12)->default('return');      // return (iade) | exchange (değişim: uymadı)
            $t->string('reason', 60);
            $t->text('customer_note');
            $t->string('status', 20)->default('requested');  // requested | approved | rejected | received | refunded | exchanged
            $t->text('admin_note');
            $t->timestamps();
        });
    },
    'down' => function (Schema $schema) {
        foreach (['return_requests', 'order_history', 'order_items', 'orders', 'cart_items', 'carts', 'favorites', 'customer_points', 'customer_addresses', 'customers'] as $t) {
            $schema->drop($t);
        }
    },
];
