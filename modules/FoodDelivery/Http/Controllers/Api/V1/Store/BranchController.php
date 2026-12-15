<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Branches
 *
 * Store mobile branch list and active-branch switching.
 *
 * Clients should also send `X-Food-Store-Id` (or `food_store_id`) on subsequent
 * requests so the API resolves the branch without relying on a web session.
 */
class BranchController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * BranchController constructor.
     *
     * @param StorePortalContext $portal
     */
    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    /**
     * List branches the authenticated actor can access.
     */
    public function index(): JsonResponse
    {
        $this->authorizeStorePortal();

        $currentId = $this->portal->currentStoreId();

        $branches = $this->portal->branches()->map(fn (FoodStore $branch) => [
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

        return $this->success([
            'branches' => $branches,
            'current_store_id' => $currentId,
        ]);
    }

    /**
     * Switch the active branch (sets session) and return the selected store.
     *
     * Mobile clients should continue sending `X-Food-Store-Id` after switching.
     *
     * @bodyParam food_store_id integer required Branch id to activate.
     */
    public function switchBranch(Request $request): JsonResponse
    {
        $this->authorizeStorePortal();

        $validated = $request->validate([
            'food_store_id' => 'required|integer',
        ]);

        $store = $this->portal->setCurrentStore((int) $validated['food_store_id']);

        return response()->json([
            'success' => true,
            'message' => 'Active branch switched to '.$store->name.'.',
            'data' => [
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'slug' => $store->slug,
                    'branch_code' => $store->branch_code,
                    'approve' => (bool) $store->approve,
                    'active' => (bool) $store->active,
                    'is_open' => (bool) $store->is_open,
                ],
            ],
        ]);
    }
}
