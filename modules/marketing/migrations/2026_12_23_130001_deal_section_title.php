<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

/**
 * Fırsatlar 2 saat sürüyor: ana sayfa fırsat bölümünün başlığı "2 Saatlik Fırsat" olur.
 * Ayrı dosya, çünkü önceki güncellemeyi (add_deal_source) uygulamış sitelerde o dosya bir daha çalışmaz.
 * Başlık "Saatlik fırsat" dışında bir şeyse (elle değiştirilmişse) dokunulmaz.
 * Panelde eski varsayılanla (60 dakika) kaydedilmiş otomatik sıra süresi de 120 dakikaya çıkar.
 */
return [
    'up' => function (Schema $schema) {
        if ($schema->hasColumn('home_sections', 'id')) {
            $schema->db()->query("UPDATE home_sections SET title = '2 Saatlik Fırsat' WHERE type = 'deal' AND LOWER(TRIM(title)) IN ('saatlik fırsat', 'saatlik firsat', 'saatlik fırsatlar', '')");
        }
        if ($schema->hasColumn('settings', 'k')) {
            $schema->db()->query("UPDATE settings SET v = '120' WHERE k = 'marketing.auto_deals_minutes' AND v = '60'");
            $schema->db()->query("UPDATE settings SET v = '2 Saatlik Fırsat' WHERE k = 'marketing.auto_deals_title' AND LOWER(TRIM(v)) IN ('saatlik fırsat', 'saatlik firsat', '')");
        }
    },
    'down' => function (Schema $schema) {
    },
];
