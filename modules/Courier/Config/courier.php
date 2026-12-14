<?php

return [
    'name' => 'Courier',
    'version' => '0.1.0',
    'setting_key' => 'courier-delivery-addon',

    // Where the admin page wrappers live; `courier:uninstall` removes this folder (null = resources/js/Pages/courier).
    'wrapper_dir' => null,

    /*
    | Pool dispatch defaults (admin settings override these at runtime).
    */
    'pool' => [
        'default_radius_km' => 5,
        'max_radius_km' => 20,
        'expiry_minutes' => 15,
    ],

    // Max courier jobs a driver may hold at once (admin setting overrides).
    'max_active_jobs_per_driver' => 5,
];
