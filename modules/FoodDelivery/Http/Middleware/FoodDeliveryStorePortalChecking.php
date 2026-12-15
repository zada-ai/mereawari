<?php

namespace Modules\FoodDelivery\Http\Middleware;

use App\Base\Constants\Auth\Role as RoleConstant;
use Closure;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\FoodStoreStaff;
use Modules\FoodDelivery\Services\StorePortalActor;
use Modules\FoodDelivery\Services\StorePortalContext;
use Symfony\Component\HttpFoundation\Response;

class FoodDeliveryStorePortalChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('food-delivery.setting_key', 'food-delivery-addon'));

        if ($enabled !== 1) {
            abort(403, 'Food Delivery addon is disabled.');
        }

        if (! auth()->check()) {
            return redirect()->guest(route('store-portal.login'));
        }

        $userId = (int) auth()->id();
        $owner = FoodStoreOwner::query()->where('user_id', $userId)->first();

        if ($owner) {
            if (! auth()->user()->hasRole(RoleConstant::STORE_OWNER)) {
                abort(403, 'Store owner access required.');
            }

            if (! $owner->active) {
                abort(403, 'Your store owner account is inactive.');
            }

            $request->attributes->set('food_store_owner', $owner);
            $request->attributes->set('food_store_portal_actor', new StorePortalActor(
                StorePortalActor::TYPE_OWNER,
                $owner,
            ));

            return $next($request);
        }

        $staff = FoodStoreStaff::query()
            ->with('owner')
            ->where('user_id', $userId)
            ->where('active', true)
            ->first();

        if (! $staff) {
            abort(403, 'Store portal access required.');
        }

        if (! $staff->owner?->active) {
            abort(403, 'The store owner account linked to your staff profile is inactive.');
        }

        $request->attributes->set('food_store_owner', $staff->owner);
        $request->attributes->set('food_store_staff', $staff);
        $request->attributes->set('food_store_portal_actor', new StorePortalActor(
            StorePortalActor::TYPE_STAFF,
            $staff->owner,
            $staff,
        ));

        app(StorePortalContext::class);

        return $next($request);
    }
}
