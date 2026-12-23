<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

/** Saatlik fırsat: elle girilen / otomatik sıradan gelen fırsatı ayırır, tekrar başlatılan fırsatın kaynağını tutar. */
return [
    'up' => function (Schema $schema) {
        if (!$schema->hasColumn('deals', 'id')) {
            return;
        }
        if (!$schema->hasColumn('deals', 'source')) {
            $schema->addColumn('deals', fn(Blueprint $t) => $t->string('source', 10)->default('manual'));   // manual | auto
        }
        if (!$schema->hasColumn('deals', 'parent_id')) {
            $schema->addColumn('deals', fn(Blueprint $t) => $t->integer('parent_id'));                      // tekrar başlatılan fırsat
        }
        // fırsatlar artık 2 saat sürüyor: ana sayfa bölümünün değiştirilmemiş başlığı da güncellenir
        if ($schema->hasColumn('home_sections', 'id')) {
            $schema->db()->query("UPDATE home_sections SET title = '2 Saatlik Fırsat' WHERE type = 'deal' AND title = 'Saatlik fırsat'");
        }
    },
    'down' => function (Schema $schema) {
    },
];
