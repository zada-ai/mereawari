<?php

return [
    'name' => 'Grocery',
    'version' => '0.1.0',
    'setting_key' => 'grocery-delivery-addon',
    'user_web_setting_key' => 'grocery-delivery-user-web-addon',

    /*
    | Demo catalog seeding — override in .env so grocery stores appear near your test location.
    | Example: GROCERY_DEMO_BASE_LAT=12.9716 GROCERY_DEMO_BASE_LNG=77.5946 GROCERY_DEMO_BASE_CITY=Bengaluru
    */
    'demo_catalog' => [
        'base_latitude' => env('GROCERY_DEMO_BASE_LAT'),
        'base_longitude' => env('GROCERY_DEMO_BASE_LNG'),
        'base_city' => env('GROCERY_DEMO_BASE_CITY'),
        'base_address_prefix' => env('GROCERY_DEMO_BASE_ADDRESS'),
        'delivery_radius_km' => (float) (env('GROCERY_DEMO_DELIVERY_RADIUS_KM') ?: 15),
    ],
];
