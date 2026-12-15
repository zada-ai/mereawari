<?php

namespace Modules\Pharmacy\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * @group Pharmacy-Api-Status
 *
 * Module enablement and feature flags for pharmacy clients.
 */
class StatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $enabled = (int) get_settings('pharmacy-delivery-addon') === 1;
        $showOnUserApp = (int) get_settings('pharmacy_show_on_user_app') === 1;

        return response()->json([
            'success' => true,
            'module' => 'pharmacy',
            'version' => config('pharmacy.version', '0.1.0'),
            'status' => 'ok',
            'enabled' => $enabled,
            'show_on_user_app' => $showOnUserApp && $enabled,
        ]);
    }
}
