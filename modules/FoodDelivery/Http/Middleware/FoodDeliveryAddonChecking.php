<?php

namespace Modules\FoodDelivery\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FoodDeliveryAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('food-delivery.setting_key', 'food-delivery-addon'));

        if ($enabled !== 1) {
            abort(403, 'Food Delivery addon is disabled.');
        }

        return $next($request);
    }
}
