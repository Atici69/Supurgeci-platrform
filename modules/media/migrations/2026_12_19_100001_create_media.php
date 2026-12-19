<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('media', function (Blueprint $t) {
            $t->id();
            $t->string('path', 255)->unique();      // 2026/12/ab12cd34.jpg (storage/uploads altında)
            $t->string('original_name', 255);
            $t->string('mime', 60);
            $t->integer('size');
            $t->integer('width');
            $t->integer('height');
            $t->string('alt', 255);
            $t->string('checksum', 64)->index();    // aynı dosyayı iki kez saklamamak için
            $t->string('source_url', 1000);         // içe aktarmada kaynak adres
            $t->foreignId('user_id');
            $t->timestamps();
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('media');
    },
];
