<?php

namespace Modules\FoodDelivery\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * @group Food-Api-Status
 *
 * Module enablement and feature flags for food delivery clients.
 */
class StatusController extends Controller
{
    /**
     * Return food-delivery module status and client feature flags.
     */
    public function __invoke(): JsonResponse
    {
        $enabled = (int) get_settings('food-delivery-addon') === 1;
        $showOnUserApp = (int) get_settings('food_show_on_user_app') === 1;
        $customerOrdering = (int) get_settings('food-delivery-user-web-addon') === 1;

        return response()->json([
            'success' => true,
            'module' => 'food-delivery',
            'version' => config('food-delivery.version', '0.1.0'),
            'status' => 'ok',
            'enabled' => $enabled,
            'show_on_user_app' => $showOnUserApp && $enabled,
            'customer_ordering_enabled' => $customerOrdering && $enabled,
        ]);
    }
}
