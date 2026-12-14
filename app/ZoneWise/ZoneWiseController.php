<?php

namespace App\ZoneWise;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** ZONEWISE: small admin endpoints used by resources/js/zonewise.js */
class ZoneWiseController extends Controller
{
    public function zones()
    {
        $zones = DB::table('zones')
            ->leftJoin('service_locations', 'service_locations.id', '=', 'zones.service_location_id')
            ->where('zones.active', 1)
            ->orderBy('service_locations.name')
            ->orderBy('zones.name')
            ->get(['zones.id', 'zones.name', 'zones.service_location_id', 'service_locations.name as service_location_name']);

        return response()->json(['zones' => $zones]);
    }

    public function status(Request $request, string $page)
    {
        $zone = (string) $request->query('zone_id', '');
        return response()->json(['own' => $zone !== '' && ZoneSql::hasOwn($page, $zone)]);
    }

    public function reset(Request $request, string $page)
    {
        $zone = (string) $request->input('zone_id', '');
        if ($zone === '' || !DB::table('zones')->where('id', $zone)->exists()) {
            return response()->json(['alertMessage' => 'Select a zone first.'], 422);
        }
        $removed = ZoneSql::reset($page, $zone);
        if (class_exists(\App\Models\Setting::class)) {
            \App\Models\Setting::clearSettingsCache();
        }
        return response()->json(['successMessage' => 'This zone now uses the default settings.', 'removed' => $removed]);
    }
}
