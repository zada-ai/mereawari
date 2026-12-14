<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use App\Models\Driver\Cod\DriverCodBalance;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodRefundRequest;

/**
 * @group Food-Api-Admin-Ops-Snapshot
 *
 * Lightweight ops snapshot for admin shell / future polling.
 */
class FoodOpsSnapshotController extends Controller
{
    /**
     * Return counts for waiting orders, overdue unaccepted, pending refunds, and COD outstanding.
     */
    public function __invoke(): JsonResponse
    {
        $unacceptedMins = max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1);

        return response()->json([
            'placed_waiting' => FoodOrder::query()->where('status', FoodOrderStatus::Placed)->count(),
            'unaccepted_overdue' => FoodOrder::query()
                ->where('status', FoodOrderStatus::Placed)
                ->where('created_at', '<=', now()->subMinutes($unacceptedMins))
                ->count(),
            'pending_refunds' => FoodRefundRequest::query()->where('status', 'requested')->count(),
            'cod_outstanding' => round((float) DriverCodBalance::query()->sum('outstanding_amount'), 2),
        ]);
    }
}
