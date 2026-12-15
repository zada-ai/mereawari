<?php

return [
    'name' => 'Ecommerce',
    'version' => '0.1.0',
    'setting_key' => 'ecommerce-addon',
    'user_web_setting_key' => 'ecommerce-user-web-addon',
    'customer_name' => 'Marketplace',

    /*
    | Demo catalog seeding — override in .env so ecommerce stores appear near your test location.
    | Example: ECOMMERCE_DEMO_BASE_LAT=12.9716 ECOMMERCE_DEMO_BASE_LNG=77.5946 ECOMMERCE_DEMO_BASE_CITY=Bengaluru
    */
    'demo_catalog' => [
        'base_latitude' => env('ECOMMERCE_DEMO_BASE_LAT'),
        'base_longitude' => env('ECOMMERCE_DEMO_BASE_LNG'),
        'base_city' => env('ECOMMERCE_DEMO_BASE_CITY'),
        'base_address_prefix' => env('ECOMMERCE_DEMO_BASE_ADDRESS'),
        'delivery_radius_km' => (float) (env('ECOMMERCE_DEMO_DELIVERY_RADIUS_KM') ?: 15),
    ],
];
