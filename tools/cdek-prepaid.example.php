<?php
declare(strict_types=1);

// Example for the local preview. Confirm the tariff, folded quantities and
// gross weights before using these values with the store's actual orders.
// Box dimensions (cm) and limits (g) from https://www.cdek.ru/ru/package/
return [
    'enabled' => true,
    'estimate_enabled' => true,
    'origin_city_code' => 44, // Москва
    'tariff_codes' => [136],
    'packages_by_category' => [
        'tee' => ['weight' => 500, 'length' => 23, 'width' => 19, 'height' => 10],
        'hoodie' => ['weight' => 800, 'length' => 33, 'width' => 25, 'height' => 15],
    ],
    'packing_mode' => 'single_box',
    'packing_units_by_category' => ['tee' => 1, 'hoodie' => 2],
    'single_box_rules' => [
        ['size' => 'S', 'cdek_service' => 'CARTON_BOX_S_2_KILOS', 'capacity_units' => 1,
            'box' => ['length' => 23, 'width' => 19, 'height' => 10], 'max_weight' => 2000, 'tare_weight' => 0],
        // Keep two hoodies in L to avoid crushing them. One hoodie plus a tee fits in M.
        ['size' => 'M', 'cdek_service' => 'CARTON_BOX_M', 'capacity_units' => 4, 'max_by_category' => ['hoodie' => 1],
            'box' => ['length' => 33, 'width' => 25, 'height' => 15], 'max_weight' => 5000, 'tare_weight' => 0],
        ['size' => 'L', 'cdek_service' => 'CARTON_BOX_L_12_KILOS', 'capacity_units' => 8,
            'box' => ['length' => 31, 'width' => 25, 'height' => 38], 'max_weight' => 12000, 'tare_weight' => 0],
        ['size' => 'XL', 'cdek_service' => 'CARTON_BOX_XL_18_KILOS', 'capacity_units' => 12,
            'box' => ['length' => 60, 'width' => 35, 'height' => 30], 'max_weight' => 18000, 'tare_weight' => 0],
    ],
];
