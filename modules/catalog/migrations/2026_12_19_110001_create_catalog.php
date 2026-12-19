<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id');
            $t->string('name', 150);
            $t->string('slug', 190)->unique();
            $t->longText('description');
            $t->foreignId('image_id');
            $t->integer('sort');
            $t->boolean('active')->default(1);
            $t->boolean('in_menu')->default(1);
            $t->string('seo_title', 190);
            $t->string('seo_description', 320);
            $t->integer('legacy_id');
            $t->timestamps();
        });
        $schema->create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('slug', 150)->unique();
            $t->foreignId('logo_id');
            $t->foreignId('card_image_id');               // yedek parça marka kartı görseli (boşsa ürün fotoğraflarından)
            $t->string('color', 9);                        // kart başlık rengi, ör. #e4002b
            $t->longText('description');
            $t->boolean('active')->default(1);
            $t->boolean('featured');
            $t->integer('sort');
            $t->string('seo_title', 190);
            $t->string('seo_description', 320);
            $t->integer('legacy_id');
            $t->timestamps();
        });
        $schema->create('products', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 80)->unique();
            $t->string('barcode', 60)->index();
            $t->string('name', 255);
            $t->string('slug', 255)->unique();
            $t->foreignId('brand_id');
            $t->foreignId('category_id');                 // ana kategori (adres ve kırıntı için)
            $t->string('model', 120);
            $t->string('short_description', 500);
            $t->longText('description');
            $t->longText('specs');                        // JSON: [{"k":"Emiş gücü","v":"4000 Pa"}]
            $t->decimal('price');                         // KDV dahil satış fiyatı
            $t->decimal('compare_price');                 // üstü çizili eski fiyat (0 = yok)
            $t->decimal('cost');                          // alış (KDV dahil)
            $t->integer('vat_rate')->default(20);
            $t->integer('stock');
            $t->boolean('track_stock')->default(1);
            $t->boolean('allow_backorder');
            $t->string('item_condition', 20)->default('new');  // new | used | refurbished (ikinci el)
            $t->integer('warranty_months')->default(24);
            $t->decimal('weight', 8, 2);
            $t->decimal('desi', 8, 2);
            $t->boolean('active')->default(1);
            $t->boolean('featured');
            $t->integer('sort');
            $t->integer('views');
            $t->integer('sold_count');
            $t->decimal('rating', 3, 2);
            $t->integer('review_count');
            $t->string('seo_title', 190);
            $t->string('seo_description', 320);
            $t->foreignId('supplier_id');
            $t->string('supplier_code', 120);
            $t->boolean('price_locked');                  // XML güncellemesi fiyatı değiştirmesin
            $t->integer('legacy_id');
            $t->timestamps();
            $t->addIndex(['active', 'category_id']);
            $t->addIndex(['supplier_id', 'supplier_code']);
            $t->addIndex(['active', 'featured']);
        });
        $schema->create('product_categories', function (Blueprint $t) {
            $t->foreignId('product_id');
            $t->foreignId('category_id');
            $t->addIndex(['product_id', 'category_id'], true);
        });
        $schema->create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->foreignId('media_id');
            $t->string('alt', 255);
            $t->integer('sort');
        });
        $schema->create('product_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->string('name', 80);                       // Renk, Model, Paket
            $t->longText('option_values');                       // JSON: ["Siyah","Beyaz"]
            $t->integer('sort');
        });
        $schema->create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->string('sku', 80)->unique();
            $t->string('barcode', 60);
            $t->string('title', 190);                     // "Siyah / 2 Fırça"
            $t->longText('option_map');                   // JSON: {"Renk":"Siyah"}
            $t->decimal('price');                         // 0 = ürün fiyatı
            $t->decimal('compare_price');
            $t->integer('stock');
            $t->foreignId('image_id');
            $t->boolean('active')->default(1);
            $t->integer('sort');
        });
    },
    'down' => function (Schema $schema) {
        foreach (['product_variants', 'product_options', 'product_images', 'product_categories', 'products', 'brands', 'categories'] as $t) {
            $schema->drop($t);
        }
    },
];
