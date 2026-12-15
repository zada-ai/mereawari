<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Admin\VehicleType;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;

/**
 * @group Map-Icons
 *
 * The top-view map marker images the admin uploaded per vehicle type, keyed by the type's icon type
 * (`motor_bike`, `hatchback`, ...), so the user and driver apps can draw them instead of their built-in icons.
 */
class MapIconController extends BaseController
{
    /**
     * @response {"success": true, "data": {"motor_bike": "https://.../bike.png"}}
     */
    public function index(): JsonResponse
    {
        $icons = [];

        if (Schema::hasColumn('vehicle_types', 'map_icon')) {
            VehicleType::query()
                ->where('active', true)
                ->whereNotNull('map_icon')
                ->where('map_icon', '!=', '')
                ->orderBy('id')
                ->get(['id', 'icon_types_for', 'map_icon'])
                ->each(function (VehicleType $type) use (&$icons) {
                    // First active type per icon type wins; the apps match on that key.
                    if ($type->icon_types_for && $type->map_icon && ! isset($icons[$type->icon_types_for])) {
                        $icons[$type->icon_types_for] = $type->map_icon;
                    }
                });
        }

        return response()->json(['success' => true, 'data' => (object) $icons]);
    }
}
