<?php

return [
    'name' => 'Food Delivery',
    'version' => '0.1.0',
    'setting_key' => 'food-delivery-addon',
    'user_web_setting_key' => 'food-delivery-user-web-addon',

    /*
    | Demo catalog seeding — override in .env so restaurants appear near your test location.
    | Example: FOOD_DEMO_BASE_LAT=12.9716 FOOD_DEMO_BASE_LNG=77.5946 FOOD_DEMO_BASE_CITY=Bengaluru
    */
    'demo_catalog' => [
        'base_latitude' => env('FOOD_DEMO_BASE_LAT'),
        'base_longitude' => env('FOOD_DEMO_BASE_LNG'),
        'base_city' => env('FOOD_DEMO_BASE_CITY'),
        'base_address_prefix' => env('FOOD_DEMO_BASE_ADDRESS'),
        'delivery_radius_km' => (float) (env('FOOD_DEMO_DELIVERY_RADIUS_KM') ?: 15),
    ],
];
