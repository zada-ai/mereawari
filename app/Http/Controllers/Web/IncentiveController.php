<?php

namespace App\Http\Controllers\Web;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Admin\ServiceLocation;
use App\Models\Admin\Incentive;
use Illuminate\Validation\ValidationException;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use Illuminate\Support\Facades\Log;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Http\Controllers\Controller;
use App\Models\Admin\ZoneType;

class IncentiveController extends Controller
{
   
    public function index(ZoneType $zoneType)
    {
        $dailyIncentives = Incentive::where('zone_type_id',$zoneType->id)->where('mode', 'daily')->orderBy('ride_count','ASC')->get();
        $weeklyIncentives = Incentive::where('zone_type_id',$zoneType->id)->where('mode', 'weekly')->orderBy('ride_count','ASC')->get();
    
        return inertia('pages/incentive/index', ['dailyIncentives' => $dailyIncentives,
            'app_for'=>env("APP_FOR"),
            'weeklyIncentives' => $weeklyIncentives,
         'zone_type'=> $zoneType]);
    } 
    public function update(Request $request)
    {
        $daily = is_array($request->Daily) ? $request->Daily : [];
        $weekly = is_array($request->Weekly) ? $request->Weekly : [];
        $zoneTypeId = $request->zone_type_id
            ?? ($daily[0]['zone_type_id'] ?? null)
            ?? ($weekly[0]['zone_type_id'] ?? null);

        \Illuminate\Support\Facades\DB::transaction(function () use ($daily, $weekly, $zoneTypeId) {
            if ($zoneTypeId) {
                Incentive::whereIn('mode', ['daily', 'weekly'])
                    ->where('zone_type_id', $zoneTypeId)
                    ->lockForUpdate()
                    ->delete();
            }

            $seenDaily = [];
            foreach ($daily as $item) {
                $rc = $item['ride_count'] ?? null;
                if ($rc === null || isset($seenDaily[$rc])) {
                    continue;
                }
                $seenDaily[$rc] = true;
                Incentive::create([
                    'mode' => 'daily',
                    'ride_count' => $rc,
                    'amount' => $item['amount'],
                    'zone_type_id' => $item['zone_type_id'] ?? $zoneTypeId,
                ]);
            }

            $seenWeekly = [];
            foreach ($weekly as $item) {
                $rc = $item['ride_count'] ?? null;
                if ($rc === null || isset($seenWeekly[$rc])) {
                    continue;
                }
                $seenWeekly[$rc] = true;
                Incentive::create([
                    'mode' => 'weekly',
                    'ride_count' => $rc,
                    'amount' => $item['amount'],
                    'zone_type_id' => $item['zone_type_id'] ?? $zoneTypeId,
                ]);
            }
        });

        return back()->with('success', 'Incentives updated successfully.');
    } 
}


