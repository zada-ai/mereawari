<?php

namespace App\Http\Controllers\Api\V1\Request;

use App\Models\Admin\Promo;
use App\Http\Controllers\Api\V1\BaseController;
use App\Transformers\Requests\PromoCodesTransformer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * @group User-trips-apis
 *
 * APIs for User-trips apis
 */
class PromoCodeController extends BaseController
{
    protected $promocode;

    public function __construct(Promo $promocode)
    {
        $this->promocode = $promocode;
    }

    /**
    * List Promo codes for user
    * @responseFile responses/user/trips/promocode-list.json
    */
    public function index()
    {
        $zone_detail = find_zone(request()->input('pick_lat'), request()->input('pick_lng'));

        $current_date = Carbon::today()->toDateTimeString();
        
        $user = auth()->user();

        $query = $this->promocode->where('from', '<=', $current_date)->where('to', '>=', $current_date)->where('service_location_id', $user->service_location_id)->where('active',1)->where(function ($q) use ($user, $zone_detail) {
            $q->where('user_specific', 0);

            // User-specific promos (only for assigned users)
            if ($user) {
                $q->orWhere(function ($sub) use ($user, $zone_detail) {
                    $sub->where('user_specific', 1)
                        ->whereHas('promoCodeUsers', function ($q2) use ($user, $zone_detail) {
                            $q2->where('user_id', $user->id);
                        });
                });
            }
        })->get();

    // Inject redeemed promo code into request
        if ($user) {
            $redeemedPromo = Cache::store('file')->get('active_promo_user_'.$user->id);
            if ($redeemedPromo) {
                request()->merge([
                    'coupon_code' => $redeemedPromo
                ]);
            }
        }


        $result = fractal($query, new PromoCodesTransformer);

        return $this->respondSuccess($result, 'promo_listed');
    }

     public function redeem(Request $request)
    {
        $request->validate([
            'promo_code' => 'required|string'
        ]);

        $user = auth()->user();

        // Store applied promo (1 min or configurable)
        // The array cache driver is scoped to the current request. Keep the
        // selected promo in the file store so it remains available to the
        // subsequent promo-list and ETA requests regardless of CACHE_DRIVER.
        Cache::store('file')->put(
            'active_promo_user_'.$user->id,
            $request->promo_code,
            now()->addMinute()
        );

        return $this->respondSuccess([], 'promo_applied');
    }

    public function clear()
    {
        $user = auth()->user();

        if ($user) {
            Cache::store('file')->forget('active_promo_user_'.$user->id);
        }

        return $this->respondSuccess([], 'promo_cleared');
    }
}
