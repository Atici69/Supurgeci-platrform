<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;
use Sp\Modules\Catalog\StickPartText;

return [
    // Dikey süpürge yedek parçalarının açıklamalarındaki "robot süpürge ile uyumlu", "Robotu kapatın…" gibi
    // içe aktarmadan kalan ifadeleri düzeltir. Ürün adı ve adresi değişmez.
    'up' => function (Schema $schema) {
        StickPartText::fixStored($schema->db());
    },
    'down' => function (Schema $schema) {
    },
];
