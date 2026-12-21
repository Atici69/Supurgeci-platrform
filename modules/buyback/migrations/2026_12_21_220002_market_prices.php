<?php
declare(strict_types=1);

use Sp\Core\Database\Schema;

return [
    // Robotunu sat sıfır fiyatları (Yakup 2026-12-21: "en uygun fiyatı seç, doldur"). Kaynak: Cimri'de satıcıların en ucuz sıfır fiyatı.
    // Yalnızca fiyatı boş (0) olan modellere yazılır; panelde elle girilmiş fiyat korunur.
    // Satıştan kalkmış ve yeni modelinden pahalı listelenen eski modeller (ör. S7, S8 MaxV Ultra) bilerek boş bırakıldı:
    // onlarda müşteri "Size özel teklif" görür, fiyatı ekip verir.
    'up' => function (Schema $schema) {
        $db = $schema->db();
        $prices = [
            'Roborock' => ['Q7 Max' => 22252.44, 'Q7 Max+' => 36360.90, 'Q8 Max' => 19999, 'Q8 Max+' => 40931.10, 'Q Revo S' => 44999,
                'Q Revo MaxV' => 50255.10, 'Saros 10' => 53429, 'Saros 10R' => 52499],
            'Dreame' => ['D9 Max' => 9362.31, 'D10 Plus' => 16469.10, 'D10s' => 13020, 'L20 Ultra' => 29999, 'L40 Ultra' => 37169.10, 'X40 Ultra' => 29399],
            'Ecovacs' => ['Deebot N10' => 10998.99, 'Deebot T20 Omni' => 29699.10, 'Deebot X2 Omni' => 30599.10],
            'iRobot' => ['Roomba j7' => 17999.05, 'Roomba j9+' => 28791, 'Roomba Combo Essential' => 8419.50, 'Braava jet m6' => 20400],
            'Xiaomi' => ['Mi Robot Vacuum Mop 2 Pro' => 18422.11, 'Robot Vacuum S10' => 13401, 'Robot Vacuum S10+' => 19799.10, 'Robot Vacuum X10' => 22319.10,
                'Robot Vacuum X10+' => 26999.10, 'Robot Vacuum X20+' => 31481.10],
            'Narwal' => ['Freo X Ultra' => 28597.57, 'Freo Z Ultra' => 29444.90],
            'Samsung' => ['POWERbot VR7000' => 19800, 'Bespoke Jet Bot Combo AI' => 61199.10],
            'Philips' => ['HomeRun 2000 Serisi' => 11219, 'HomeRun 3000 Serisi' => 12999, 'HomeRun 7000 Serisi' => 16999],
            'Kärcher' => ['RCV 3' => 12400, 'RCV 5' => 15075],
            'Lydsto' => ['R1' => 44099.10],
        ];
        $older = ['Narwal' => '2026-10-06'];   // Cimri'nin o tarihli kaydından
        foreach ($prices as $brand => $models) {
            $bid = (int) $db->value('SELECT id FROM bb_brands WHERE name = ?', [$brand]);
            if (!$bid) {
                continue;
            }
            foreach ($models as $name => $price) {
                $id = (int) $db->value('SELECT id FROM bb_models WHERE brand_id = ? AND name = ? AND (new_price IS NULL OR new_price <= 0)', [$bid, $name]);
                if ($id) {
                    $db->update('bb_models', ['new_price' => (float) $price, 'price_source' => 'Cimri, en ucuz sıfır fiyat',
                        'price_date' => $older[$brand] ?? '2026-12-21'], ['id' => $id]);
                }
            }
        }
    },
    'down' => function (Schema $schema) {
    },
];
