<?php

namespace Modules\FoodDelivery\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FoodDeliveryUserWebAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(
            config('food-delivery.user_web_setting_key', 'food-delivery-user-web-addon')
        );

        if ($enabled !== 1) {
            abort(403, 'Food Delivery customer ordering is disabled.');
        }

        return $next($request);
    }
}
