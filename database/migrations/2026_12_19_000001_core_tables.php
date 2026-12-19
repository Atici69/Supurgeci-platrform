<?php
/** Çekirdek tablolar: ayarlar, kullanıcı/rol/izin, modüller, kuyruk, API, webhook, kayıt, yönlendirme. */
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Database;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema, Database $db) {
        $schema->create('settings', function (Blueprint $t) {
            $t->string('k', 120)->unique();
            $t->longText('v');
        });
        $schema->create('users', function (Blueprint $t) {
            $t->id();
            $t->string('email', 190)->unique();
            $t->string('password', 255);
            $t->string('name', 120);
            $t->boolean('active')->default(1);
            $t->dateTime('last_login_at');
            $t->timestamps();
        });
        $schema->create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 120);
            $t->string('description', 255);
        });
        $schema->create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 120)->unique();
            $t->string('label', 190);
            $t->string('module', 60);
        });
        $schema->create('role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id');
            $t->string('permission', 120);
            $t->addIndex(['role_id', 'permission'], true);
        });
        $schema->create('user_roles', function (Blueprint $t) {
            $t->foreignId('user_id');
            $t->foreignId('role_id');
            $t->addIndex(['user_id', 'role_id'], true);
        });
        $schema->create('modules', function (Blueprint $t) {
            $t->string('slug', 60)->unique();
            $t->string('version', 20);
            $t->boolean('enabled')->default(1);
            $t->dateTime('installed_at');
            $t->dateTime('updated_at');
        });
        $schema->create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('type', 80)->index();
            $t->longText('payload');
            $t->longText('state');
            $t->string('status', 20)->default('pending');
            $t->integer('attempts');
            $t->integer('max_attempts')->default(5);
            $t->integer('progress');
            $t->string('message', 500);
            $t->string('unique_key', 190)->nullable()->index();
            $t->dateTime('available_at');
            $t->dateTime('finished_at');
            $t->timestamps();
            $t->addIndex(['status', 'available_at']);
        });
        $schema->create('scheduled_tasks', function (Blueprint $t) {
            $t->string('name', 120)->unique();
            $t->dateTime('last_run_at');
            $t->string('last_status', 255);
        });
        $schema->create('api_keys', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('token_prefix', 12);
            $t->string('token_hash', 64)->unique();
            $t->string('scopes', 500);
            $t->integer('rate_limit')->default(120);
            $t->boolean('active')->default(1);
            $t->dateTime('last_used_at');
            $t->dateTime('created_at');
        });
        $schema->create('rate_limits', function (Blueprint $t) {
            $t->string('k', 40)->unique();
            $t->integer('hits');
            $t->bigInteger('window_start')->index();
        });
        $schema->create('webhooks', function (Blueprint $t) {
            $t->id();
            $t->string('url', 500);
            $t->string('events', 1000);
            $t->string('secret', 80);
            $t->boolean('active')->default(1);
            $t->integer('last_status');
            $t->dateTime('last_sent_at');
            $t->dateTime('created_at');
        });
        $schema->create('activity_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id');
            $t->string('action', 120)->index();
            $t->string('subject_type', 60);
            $t->integer('subject_id');
            $t->text('details');
            $t->string('ip', 60);
            $t->dateTime('created_at')->index();
        });
        $schema->create('redirects', function (Blueprint $t) {
            $t->id();
            $t->string('source', 500)->unique();
            $t->string('target', 500);
            $t->integer('status')->default(301);
            $t->integer('hits');
            $t->dateTime('created_at');
        });

        $db->insert('roles', ['slug' => 'admin', 'name' => 'Yönetici', 'description' => 'Tüm yetkiler']);
        $db->insert('roles', ['slug' => 'editor', 'name' => 'İçerik/Katalog editörü', 'description' => 'Ürün, kategori ve içerik yönetimi']);
        $db->insert('roles', ['slug' => 'support', 'name' => 'Müşteri destek', 'description' => 'Sipariş ve müşteri görüntüleme, iade işlemleri']);
    },
    'down' => function (Schema $schema) {
        foreach (['redirects', 'activity_log', 'webhooks', 'rate_limits', 'api_keys', 'scheduled_tasks', 'jobs', 'modules',
                     'user_roles', 'role_permissions', 'permissions', 'roles', 'users', 'settings'] as $t) {
            $schema->drop($t);
        }
    },
];
