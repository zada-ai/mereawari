<?php

namespace Modules\Grocery\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * @group Grocery-Api-Status
 *
 * Module enablement and feature flags for grocery clients.
 */
class StatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $enabled = (int) get_settings('grocery-delivery-addon') === 1;
        $showOnUserApp = (int) get_settings('grocery_show_on_user_app') === 1;

        return response()->json([
            'success' => true,
            'module' => 'grocery',
            'version' => config('grocery.version', '0.1.0'),
            'status' => 'ok',
            'enabled' => $enabled,
            'show_on_user_app' => $showOnUserApp && $enabled,
        ]);
    }
}
