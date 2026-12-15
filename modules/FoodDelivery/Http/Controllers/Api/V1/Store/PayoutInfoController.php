<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\StorePayoutMethodService;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Payout-Info
 *
 * Store mobile payout method selection and bank/account field values.
 */
class PayoutInfoController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * PayoutInfoController constructor.
     *
     * @param  StorePayoutMethodService  $payoutMethods
     * @param  StorePortalContext  $portal
     */
    public function __construct(
        private readonly StorePayoutMethodService $payoutMethods,
        private readonly StorePortalContext $portal,
    ) {
    }

    /**
     * Return payout method options and saved field values for the active branch.
     */
    public function show(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePayout($portal);

        $store = $this->portal->resolveCurrentStore();

        return response()->json([
            'success' => true,
            'data' => $this->payoutMethods->storePortalPayload($store),
        ]);
    }

    /**
     * Update the branch payout method and its field values.
     */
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

        $store = $this->payoutMethods->validateAndSave(
            $store,
            (int) $validated['method_id'],
            $fieldValues,
        );

        return response()->json([
            'success' => true,
            'message' => 'Payout details saved successfully.',
            'data' => $this->payoutMethods->storePortalPayload($store),
        ]);
    }
}
