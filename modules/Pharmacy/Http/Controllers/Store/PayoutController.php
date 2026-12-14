<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Services\PharmacyStorePayoutMethodService;

/**
 * @group Pharmacy-Store-Payout
 *
 * Store portal payout method selection and bank/account field values. Reuses
 * Food's payout method/field definitions directly — see PharmacyStorePayoutMethodService.
 */
class PayoutController extends Controller
{
    use ResolvesStorePortal;

    public function __construct(private readonly PharmacyStorePayoutMethodService $payoutMethods)
    {
    }

    /**
     * Render the payout details page for the active branch.
     */
    public function index(): Response
    {
        if (! $this->portal()->canEditPayout()) {
            abort(403, 'Payout settings are available to store owners only.');
        }

        return Inertia::render('pharmacy-delivery/store/payout', array_merge($this->portalPageProps(), [
            'payout' => $this->payoutMethods->storePortalPayload($this->ownedStore()),
        ]));
    }

    /**
     * Update the active branch's payout method and field values.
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

        $store = $this->payoutMethods->validateAndSave($store, (int) $validated['method_id'], $fieldValues);

        return response()->json([
            'successMessage' => 'Payout details saved successfully.',
            'payout' => $this->payoutMethods->storePortalPayload($store),
        ]);
    }
}
