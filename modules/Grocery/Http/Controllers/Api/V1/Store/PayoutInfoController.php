<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\GroceryStorePayoutMethodService;
use Modules\Grocery\Services\StorePortalContext;

/**
 * @group Grocery-Store-Api-Payout-Info
 *
 * Store mobile payout method selection and bank/account field values. Reuses
 * Food's payout method/field definitions directly — see GroceryStorePayoutMethodService.
 */
class PayoutInfoController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly GroceryStorePayoutMethodService $payoutMethods,
        private readonly StorePortalContext $portal,
    ) {
    }

    public function show(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePayout($portal);

        $store = $this->portal->resolveCurrentStore();

        return $this->success($this->payoutMethods->storePortalPayload($store));
    }

    public function update(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePayout($portal);
        $this->denyIfDemo();

        $validated = $request->validate([
            'method_id' => 'required|integer|exists:food_store_payout_methods,id',
        ]);

        $store = $this->portal->resolveCurrentStore();
        $fieldValues = $request->except(['method_id']);

        $store = $this->payoutMethods->validateAndSave($store, (int) $validated['method_id'], $fieldValues);

        return response()->json([
            'success' => true,
            'message' => 'Payout details saved successfully.',
            'data' => $this->payoutMethods->storePortalPayload($store),
        ]);
    }
}
