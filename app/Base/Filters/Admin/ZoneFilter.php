<?php

namespace App\Base\Filters\Admin;

use App\Base\Libraries\QueryFilter\FilterContract;
use Carbon\Carbon;

/**
 * Test filter to demonstrate the custom filter usage.
 * Delete later.
 */
class ZoneFilter implements FilterContract {
	/**
	 * The available filters.
	 *
	 * @return array
	 */
	public function filters() {
        return [
            'status','search','service_location_id','country_id',
        ];
	}

    public static function forMobileApi($serviceLocationId)
    {
        return \App\Models\Admin\Zone::forMobileServiceLocation($serviceLocationId);
    }

    public static function composeDriverZoneConstraint($zoneId): ?\Closure
    {
        if ($zoneId === null || $zoneId === '' || $zoneId === 'all') {
            return null;
        }
        return function ($builder) use ($zoneId) {
            \App\Models\Admin\Zone::filterDriverBuilder($builder, $zoneId);
        };
    }
    /**
    * Default column to sort.
    *
    * @return string
    */
    public function defaultSort()
    {
        return '-created_at';
    }
	public function status($builder, $value = 0) 
    {
		$builder->where('active', $value);
    }
    public function search($builder, $value=null) {
        $builder->where('name','LIKE','%'.$value.'%');
    }
    public function service_location_id($builder, $value=null) {
        $builder->whereIn('service_location_id',get_user_location_ids(auth()->user()));
        if($value !== "all" && $value !== null && $value !== ''){
            $builder->where('service_location_id',$value);
        }
    }

    public function country_id($builder, $value = null) {
        if ($value === null || $value === '' || $value === 'all') {
            return;
        }
        $ids = \App\Models\Admin\ServiceLocation::where('country', $value)->pluck('id');
        $builder->whereIn('service_location_id', $ids);
    }

}
