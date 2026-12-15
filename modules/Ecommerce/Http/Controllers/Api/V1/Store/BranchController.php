<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Branches
 *
 * Store mobile branch list and active-branch switching. Clients should also send
 * `X-Ecommerce-Store-Id` (or `ecommerce_store_id`) on subsequent requests.
 */
class BranchController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorizeStorePortal();

        $currentId = $this->portal->currentStoreId();

        $branches = $this->portal->branches()->map(fn (EcommerceStore $branch) => [
            'id' => $branch->id,
            'name' => $branch->name,
            'slug' => $branch->slug,
            'branch_code' => $branch->branch_code,
            'approve' => (bool) $branch->approve,
            'active' => (bool) $branch->active,
            'is_open' => (bool) $branch->is_open,
            'status' => $branch->status,
            'is_current' => $currentId !== null && (int) $branch->id === (int) $currentId,
        ])->values()->all();

        return $this->success(['branches' => $branches, 'current_store_id' => $currentId]);
    }

    /**
     * @bodyParam ecommerce_store_id integer required Branch id to activate.
     */
    public function switchBranch(Request $request): JsonResponse
    {
        $this->authorizeStorePortal();

        $validated = $request->validate(['ecommerce_store_id' => 'required|integer']);
        $store = $this->portal->setCurrentStore((int) $validated['ecommerce_store_id']);

        return response()->json([
            'success' => true,
            'message' => 'Active branch switched to '.$store->name.'.',
            'data' => ['store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'branch_code' => $store->branch_code,
                'approve' => (bool) $store->approve,
                'active' => (bool) $store->active,
                'is_open' => (bool) $store->is_open,
            ]],
        ]);
    }
}
