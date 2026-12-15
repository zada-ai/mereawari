<?php

return [
    'name' => 'WhatsApp Booking Agent',
    'version' => '1.0.0',
    'setting_key' => 'whatsapp-addon',

    'app_for' => env('APP_FOR'),

    'graph_api_version' => env('WHATSAPP_GRAPH_API_VERSION', 'v21.0'),
    'graph_api_base' => env('WHATSAPP_GRAPH_API_BASE', 'https://graph.facebook.com'),

    'session' => [
        'idle_minutes' => (int) env('WHATSAPP_SESSION_IDLE_MINUTES', 30),
        'default_language' => env('WHATSAPP_DEFAULT_LANGUAGE', 'en'),
    ],

    /*
    | Keyword intent map (Phase 1). Swap via IntentDetectorInterface later for AI.
    */
    'intents' => [
        'taxi' => ['taxi', 'cab', 'ride', 'car', 'airport', 'book ride', 'book taxi'],
        'delivery' => ['delivery', 'parcel', 'courier', 'package', 'send package', 'book parcel', 'send parcel', 'receive parcel', 'goods', 'shipment'],
    ],

    'webhook_path' => '/api/v1/whatsapp/webhook',

    /*
    | Ride-lifecycle events WhatsAppRideNotifier can send. An admin ties an approved template
    | (Templates page) to one of these via `event_key`, for use when the customer's 24-hour
    | session window has closed and a plain text/interactive message would be rejected by Meta.
    */
    'notification_events' => [
        'accepted', 'driver_started', 'arrived', 'trip_started', 'completed',
        'invoice', 'payment_received', 'cancelled_by_driver', 'cancelled_by_user', 'no_driver',
    ],
];
