<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        // Cihaz modelleri: markalar katalogdaki brands tablosundan gelir (Roborock, Dreame…)
        $schema->create('device_models', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id');
            $t->string('name', 120);
            $t->string('slug', 150);
            $t->text('aliases');                           // virgülle ayrılmış diğer adlar (ör. "S7 Max V, S7MaxV")
            $t->boolean('active')->default(1);
            $t->integer('sort');
            $t->timestamps();
            $t->addIndex(['brand_id', 'slug'], true, 'device_models_brand_slug_uq');
        });
        // Ürün ↔ model uyumluluğu. source: manual | auto | import; rejected: otomatik eşleşme yönetici tarafından reddedildi
        $schema->create('product_models', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id');
            $t->foreignId('model_id');
            $t->string('source', 10)->default('manual');
            $t->boolean('rejected');
            $t->dateTime('created_at')->nullable();
            $t->addIndex(['product_id', 'model_id'], true, 'product_models_pm_uq');
            $t->addIndex(['model_id'], false, 'product_models_model_idx');
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('product_models');
        $schema->drop('device_models');
    },
];
