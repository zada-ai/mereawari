<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;

/**
 * @group Pharmacy-Store-Branches
 *
 * Store portal branch list and switching the active branch context.
 */
class BranchController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the branch list page for switching between an owner's branches.
     */
    public function index(): Response
    {
        return Inertia::render('pharmacy-delivery/store/branches', $this->portalPageProps());
    }

    /**
     * Switch the active branch in the store portal session.
     */
    public function switchBranch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => 'required|integer',
        ]);

        $store = $this->portal()->setCurrentStore((int) $validated['store_id']);

        return response()->json([
            'successMessage' => 'Active branch switched to '.$store->name.'.',
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
            ],
        ]);
    }
}
