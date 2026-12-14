<?php

return [
    'name' => 'Pharmacy',
    'version' => '0.1.0',
    'setting_key' => 'pharmacy-delivery-addon',
    'user_web_setting_key' => 'pharmacy-delivery-user-web-addon',

    /*
    | Demo catalog seeding — override in .env so pharmacy stores appear near your test location.
    | Example: PHARMACY_DEMO_BASE_LAT=12.9716 PHARMACY_DEMO_BASE_LNG=77.5946 PHARMACY_DEMO_BASE_CITY=Bengaluru
    */
    'demo_catalog' => [
        'base_latitude' => env('PHARMACY_DEMO_BASE_LAT'),
        'base_longitude' => env('PHARMACY_DEMO_BASE_LNG'),
        'base_city' => env('PHARMACY_DEMO_BASE_CITY'),
        'base_address_prefix' => env('PHARMACY_DEMO_BASE_ADDRESS'),
        'delivery_radius_km' => (float) (env('PHARMACY_DEMO_DELIVERY_RADIUS_KM') ?: 15),
    ],
];
