<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('import_sources', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('type', 12);                  // xml | csv | xlsx | site
            $t->string('url', 1000);                 // XML/CSV adresi ya da site haritası
            $t->string('file_path', 255);            // yüklenen dosya (storage/imports)
            $t->string('supplier', 120);
            $t->string('item_path', 255);            // XML'de ürün düğümü (otomatik bulunur)
            $t->longText('mapping');                 // JSON: hedef alan => kaynak alan
            $t->longText('category_map');            // JSON: kaynak kategori yolu => kategori id (otomatik + elle düzeltme)
            $t->longText('rules');                   // JSON: fiyat kuralları
            $t->longText('options');                 // JSON: güncelleme seçenekleri
            $t->longText('detected');                // JSON: son analizdeki alanlar ve örnek değerler
            $t->integer('schedule_minutes');         // 0: yalnızca elle
            $t->boolean('active')->default(1);
            $t->dateTime('last_run_at')->nullable();
            $t->string('last_status', 190);
            $t->timestamps();
        });
        $schema->create('import_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id');
            $t->string('status', 12)->default('queued');   // queued | running | done | failed | cancelled
            $t->string('trigger', 12)->default('manual');  // manual | schedule | api
            $t->integer('total');
            $t->integer('processed');                         // işlenen ürün sayısı (kaldığı yer)
            $t->integer('created');
            $t->integer('updated');
            $t->integer('unchanged');
            $t->integer('skipped');
            $t->integer('errors');
            $t->integer('deactivated');
            $t->string('local_file', 255);
            $t->text('message');
            $t->dateTime('started_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
        });
        $schema->create('import_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('run_id');
            $t->string('external_id', 190);
            $t->string('name', 255);
            $t->string('status', 12);                      // created | error | skipped
            $t->foreignId('product_id');
            $t->text('message');
            $t->dateTime('created_at')->nullable();
        });
        $schema->create('import_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id');
            $t->string('external_id', 190);
            $t->foreignId('product_id');
            $t->string('hash', 40);
            $t->foreignId('last_run_id');
            $t->dateTime('updated_at')->nullable();
            $t->addIndex(['source_id', 'external_id'], true, 'import_links_src_ext_uq');
        });
    },
    'down' => function (Schema $schema) {
        foreach (['import_links', 'import_items', 'import_runs', 'import_sources'] as $t) {
            $schema->drop($t);
        }
    },
];
