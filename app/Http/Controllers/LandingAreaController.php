<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingSection;
use App\Models\Admin\Zone;
use Illuminate\Http\Request;
use MatanYadaev\EloquentSpatial\Objects\Point;

/**
 * "Check my area" on the landing page: says whether a location is inside a delivery zone.
 * It only answers yes or no; zone shapes and prices are never exposed.
 */
class LandingAreaController extends BaseController
{
    public function check(Request $request)
    {
        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        // Same zones the landing section lists: the ticked ones, or all active zones.
        $ids = array_filter((array) (LandingSection::where('key', 'zones')->first()?->settings['zone_ids'] ?? []));

        $query = Zone::where('active', true)->whereContains('coordinates', new Point((float) $data['lat'], (float) $data['lng']));

        if ($ids) {
            $query->whereIn('id', $ids);
        }

        return response()->json(['covered' => $query->exists()]);
    }
}
