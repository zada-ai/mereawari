<?php

namespace Modules\Ecommerce\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * @group Ecommerce-Api-Status
 *
 * Module enablement and feature flags for ecommerce clients.
 */
class StatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $enabled = (int) get_settings('ecommerce-addon') === 1;
        $showOnUserApp = (int) get_settings('ecommerce_show_on_user_app') === 1;

        return response()->json([
            'success' => true,
            'module' => 'ecommerce',
            'version' => config('ecommerce.version', '0.1.0'),
            'status' => 'ok',
            'enabled' => $enabled,
            'show_on_user_app' => $showOnUserApp && $enabled,
        ]);
    }
}
