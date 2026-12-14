<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Services\StorePayoutMethodService;

/**
 * @group Food-Store-Payout-Info
 *
 * Store portal payout method selection and bank/account field values.
 */
class StorePayoutInfoController extends Controller
{
    use ResolvesStorePortal;

    /**
     * StorePayoutInfoController constructor.
     *
     * @param StorePayoutMethodService $payoutMethods
     */
    public function __construct(private readonly StorePayoutMethodService $payoutMethods)
    {
    }

    /**
     * Return payout method options and saved field values for the active branch.
     */
    public function show(): JsonResponse
    {
        $this->requirePayoutAccess();

        $store = $this->ownedStore();

        return response()->json($this->payoutMethods->storePortalPayload($store));
    }

    /**
     * Update the branch payout method and its field values.
     */
    public function update(Request $request): JsonResponse
    {
        $this->requirePayoutAccess();

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'method_id' => 'required|integer|exists:food_store_payout_methods,id',
        ]);

        $store = $this->ownedStore();
        $fieldValues = $request->except(['method_id', '_token']);

        $store = $this->payoutMethods->validateAndSave(
            $store,
            (int) $validated['method_id'],
            $fieldValues,
        );

        return response()->json([
            'successMessage' => 'Payout details saved successfully.',
            'payout' => $this->payoutMethods->storePortalPayload($store),
        ]);
    }
}
