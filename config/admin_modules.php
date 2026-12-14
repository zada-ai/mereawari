<?php

/*
|--------------------------------------------------------------------------
| Admin panel module registry
|--------------------------------------------------------------------------
|
| Each entry describes one module shown in the admin module switcher.
| To add a new module later (e.g. Grocery, Courier):
|   1. Add an entry here.
|   2. Seed a "<id>-addon" row in the settings table (default '0' unless it
|      should ship enabled).
|   3. Wrap the module's routes with an "<id>_delivery_addon"-style
|      middleware that checks get_settings('<id>-addon').
|   4. Wrap its sidebar section in menu.vue with the matching check.
|
| "core" modules are always listed in the switcher (even when disabled) so
| an admin can navigate back to Settings to re-enable them. "installed_check"
| is an optional class-string; the module is only listed if that class
| exists (used for modules shipped as optional packages under modules/).
|
| The same registry drives the public customer-facing module picker (the
| landing page's "choose a service" section). A module appears there only
| if it defines 'storefront_route'; 'storefront_ready' controls whether it's
| clickable or shown as "coming soon" (installed/enabled but no customer
| web storefront built yet). Modules without a storefront at all (e.g. courier,
| which is app-only) simply omit both keys and never appear in the launcher.
|
| It also drives the shared merchant "store portal" login (App\Services\
| StorePortal\StorePortalRegistry + App\Http\Controllers\StorePortal\
| AuthController). A module is checked as a store-portal login candidate
| only if it defines 'store_portal'. Within that:
|   - owner_model / staff_model: the module's *StoreOwner / *StoreStaff
|     Eloquent classes, used only to check "does an owner/staff row with
|     this email exist in this module" — never to log in directly.
|   - auth_controller: a module Store\AuthController exposing
|     attemptPortalLogin(email, password, remember): ?array. Returns null
|     when the email isn't an owner/staff in that module at all (so the
|     shared login can fall through to the next module); otherwise an array
|     result (success or a specific validation failure) so a real record
|     match always short-circuits the search.
|   - api_auth_controller: the module's Api\V1\Store\AuthController, exposing
|     the same attemptPortalLogin(email, password): ?array contract (no
|     `remember` param — mobile tokens don't need it). Used by the shared
|     Sanctum-token mobile login (App\Http\Controllers\Api\StorePortal\
|     AuthController) the same way auth_controller is used by the shared web
|     session login.
|   - dashboard_route: named route the shared login redirects to on success.
|   - ready: false hides an existing owner/staff match behind a friendly
|     "coming soon" message instead of a dashboard redirect, for a module
|     whose web store portal hasn't shipped yet (its owner/staff tables and
|     mobile API can already exist ahead of the web UI, as Grocery's do).
|
*/

return [

    'taxi' => [
        'label' => 'Taxi & Delivery',
        'icon' => 'ri-taxi-line',
        'setting_key' => 'taxi-delivery-addon',
        'core' => true,
        'installed_check' => null,
        'dashboard' => '/dashboard',
        'fallback_dashboard' => '/module-settings',
        // Customer web booking. Only usable while the enable_web_booking_feature setting is on.
        'storefront_route' => '/create-booking',
        'storefront_ready' => true,
        // Every customer web page of the module, so the launcher can mark it as current.
        'storefront_paths' => ['/create-booking', '/profile', '/history', '/get-support', '/create-ticket', '/ticket'],
    ],

    'food' => [
        'label' => 'Food Delivery',
        'icon' => 'ri-restaurant-line',
        'setting_key' => 'food-delivery-addon',
        'core' => false,
        'installed_check' => \Modules\FoodDelivery\FoodDeliveryServiceProvider::class,
        'dashboard' => '/food-delivery/admin/dashboard',
        'fallback_dashboard' => '/food-delivery/admin/settings',
        'storefront_route' => '/food-delivery',
        'storefront_ready' => true,
        // The customer website only works while this addon switch is on.
        'user_web_setting_key' => 'food-delivery-user-web-addon',
        'store_portal' => [
            'owner_model' => \Modules\FoodDelivery\Models\FoodStoreOwner::class,
            'staff_model' => \Modules\FoodDelivery\Models\FoodStoreStaff::class,
            'auth_controller' => \Modules\FoodDelivery\Http\Controllers\Store\AuthController::class,
            'api_auth_controller' => \Modules\FoodDelivery\Http\Controllers\Api\V1\Store\AuthController::class,
            'dashboard_route' => 'food-delivery.store.dashboard',
            'ready' => true,
        ],
    ],

    'grocery' => [
        'label' => 'Grocery',
        'icon' => 'ri-shopping-basket-2-line',
        'setting_key' => 'grocery-delivery-addon',
        'core' => false,
        'installed_check' => \Modules\Grocery\GroceryServiceProvider::class,
        'dashboard' => '/grocery-delivery/admin/dashboard',
        'fallback_dashboard' => '/grocery-delivery/admin/settings',
        'storefront_route' => '/grocery-delivery',
        'storefront_ready' => true,
        // The customer website only works while this addon switch is on.
        'user_web_setting_key' => 'grocery-delivery-user-web-addon',
        'store_portal' => [
            'owner_model' => \Modules\Grocery\Models\GroceryStoreOwner::class,
            'staff_model' => \Modules\Grocery\Models\GroceryStoreStaff::class,
            'auth_controller' => \Modules\Grocery\Http\Controllers\Store\AuthController::class,
            'api_auth_controller' => \Modules\Grocery\Http\Controllers\Api\V1\Store\AuthController::class,
            'dashboard_route' => 'grocery-delivery.store.dashboard',
            'ready' => true,
        ],
    ],

    'pharmacy' => [
        'label' => 'Pharmacy',
        'icon' => 'ri-capsule-line',
        'setting_key' => 'pharmacy-delivery-addon',
        'core' => false,
        'installed_check' => \Modules\Pharmacy\PharmacyServiceProvider::class,
        'dashboard' => '/pharmacy-delivery/admin/dashboard',
        'fallback_dashboard' => '/pharmacy-delivery/admin/settings',
        'storefront_route' => '/pharmacy-delivery',
        'storefront_ready' => true,
        // The customer website only works while this addon switch is on.
        'user_web_setting_key' => 'pharmacy-delivery-user-web-addon',
        'store_portal' => [
            'owner_model' => \Modules\Pharmacy\Models\PharmacyStoreOwner::class,
            'staff_model' => \Modules\Pharmacy\Models\PharmacyStoreStaff::class,
            'auth_controller' => \Modules\Pharmacy\Http\Controllers\Store\AuthController::class,
            'api_auth_controller' => \Modules\Pharmacy\Http\Controllers\Api\V1\Store\AuthController::class,
            'dashboard_route' => 'pharmacy-delivery.store.dashboard',
            'ready' => true,
        ],
    ],

    'ecommerce' => [
        'label' => 'Ecommerce',
        'icon' => 'ri-store-3-line',
        'setting_key' => 'ecommerce-addon',
        'core' => false,
        'installed_check' => \Modules\Ecommerce\EcommerceServiceProvider::class,
        'dashboard' => '/ecommerce/admin/dashboard',
        'fallback_dashboard' => '/ecommerce/admin/settings',
        'storefront_route' => '/ecommerce',
        'storefront_ready' => true,
        // The customer website only works while this addon switch is on (default off; see ECOMMERCE_WEB_PLAN.md).
        'user_web_setting_key' => 'ecommerce-user-web-addon',
        'store_portal' => [
            'owner_model' => \Modules\Ecommerce\Models\EcommerceStoreOwner::class,
            'staff_model' => \Modules\Ecommerce\Models\EcommerceStoreStaff::class,
            'auth_controller' => \Modules\Ecommerce\Http\Controllers\Store\AuthController::class,
            'api_auth_controller' => \Modules\Ecommerce\Http\Controllers\Api\V1\Store\AuthController::class,
            'dashboard_route' => 'ecommerce.store.dashboard',
            'ready' => true,
        ],
    ],

    'courier' => [
        'label' => 'Courier',
        'icon' => 'ri-truck-line',
        'setting_key' => 'courier-delivery-addon',
        'core' => false,
        'installed_check' => \Modules\Courier\CourierServiceProvider::class,
        'dashboard' => '/courier/admin/dashboard',
        'fallback_dashboard' => '/courier/admin/settings',
        // No storefront and no store portal: couriers are booked in the apps / by dispatchers.
    ],

];
