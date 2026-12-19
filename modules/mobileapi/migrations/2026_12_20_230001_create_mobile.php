<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('mobile_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id');
            $t->string('token_hash', 64)->unique();   // sha256; düz anahtar saklanmaz
            $t->string('device', 120);
            $t->dateTime('last_used_at')->nullable();
            $t->dateTime('expires_at');
            $t->timestamps();
        });
        $schema->create('mobile_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id');
            $t->string('push_token', 190)->unique();
            $t->string('platform', 20);
            $t->timestamps();
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('mobile_devices');
        $schema->drop('mobile_tokens');
    },
];
