<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('ai_logs', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 30);                       // product | campaign | test
            $t->integer('ref_id');                        // ürün numarası vb.
            $t->string('model', 60);
            $t->integer('input_tokens');
            $t->integer('output_tokens');
            $t->decimal('cost_usd', 10, 4);
            $t->string('status', 16);                     // ok | refusal | error
            $t->string('error', 255);
            $t->foreignId('user_id');
            $t->timestamps();
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('ai_logs');
    },
];
