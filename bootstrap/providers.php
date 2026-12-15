<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\RouteServiceProvider::class,
    Modules\Courier\CourierServiceProvider::class,
    Modules\Ecommerce\EcommerceServiceProvider::class,
    Modules\FoodDelivery\FoodDeliveryServiceProvider::class,
    Modules\Grocery\GroceryServiceProvider::class,
    Modules\Pharmacy\PharmacyServiceProvider::class,
    Modules\WhatsApp\WhatsAppServiceProvider::class,
];
