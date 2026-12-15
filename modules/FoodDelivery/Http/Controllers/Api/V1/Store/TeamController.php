<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Enums\FoodStoreStaffRole;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodStoreStaff;
use Modules\FoodDelivery\Services\StorePortalContext;
use Modules\FoodDelivery\Services\StoreStaffService;

/**
 * @group Food-Store-Api-Team
 *
 * Store mobile staff/team management (owner-only).
 */
class TeamController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * TeamController constructor.
     *
     * @param StoreStaffService $staffService
     * @param StorePortalContext $portal
     */
    public function __construct(
        private readonly StoreStaffService $staffService,
        private readonly StorePortalContext $portal
    ) {
    }

    /**
     * Return staff members for the current store owner.
     */
    public function index(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);

        $staff = $this->staffService->listForOwner($this->portal->owner());

        return $this->success([
            'staff' => $staff->map(fn (FoodStoreStaff $member) => $this->formatStaff($member))->values(),
            'roles' => collect(FoodStoreStaffRole::cases())->map(fn (FoodStoreStaffRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ])->values(),
            'branches' => $this->portal->branches()->map(fn ($branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'branch_code' => $branch->branch_code,
            ])->values(),
        ]);
    }

    /**
     * Create a team member for the current store owner.
     */
    public function store(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);
        $this->denyIfDemo();

        $validated = $this->validateStaffPayload($request);

        $staff = $this->staffService->create(
            $this->portal->owner(),
            $validated,
            (int) auth()->id(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Team member added successfully.',
            'data' => ['staff' => $this->formatStaff($staff)],
        ], 201);
    }

    /**
     * Update a team member belonging to the current store owner.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);
        $this->denyIfDemo();

        $staff = $this->findOwnedStaff($id);
        $validated = $this->validateStaffPayload($request, false);

        $staff = $this->staffService->update($staff, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Team member updated successfully.',
            'data' => ['staff' => $this->formatStaff($staff)],
        ]);
    }

    /**
     * Deactivate a team member belonging to the current store owner.
     */
    public function deactivate(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);
        $this->denyIfDemo();

        $staff = $this->findOwnedStaff($id);
        $staff = $this->staffService->deactivate($staff);

        return response()->json([
            'success' => true,
            'message' => 'Team member deactivated.',
            'data' => ['staff' => $this->formatStaff($staff)],
        ]);
    }

    /** Find a staff row owned by the current store owner or fail. */
    private function findOwnedStaff(int $id): FoodStoreStaff
    {
        return FoodStoreStaff::query()
            ->where('food_store_owner_id', $this->portal->owner()->id)
            ->findOrFail($id);
    }

    /**
     * Validate create/update staff payload (password required on create).
     *
     * @return array<string, mixed>
     */
    private function validateStaffPayload(Request $request, bool $requirePassword = true): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'mobile' => 'nullable|string|max:20',
            'role' => 'required|string|in:'.implode(',', FoodStoreStaffRole::values()),
            'branch_ids' => 'required|array|min:1',
            'branch_ids.*' => 'integer',
            'active' => 'sometimes|boolean',
        ];

        if ($requirePassword) {
            $rules['password'] = 'required|string|min:6';
        } else {
            $rules['password'] = 'nullable|string|min:6';
        }

        return $request->validate($rules);
    }

    /**
     * Shape a staff model for the mobile team UI.
     *
     * @return array<string, mixed>
     */
    private function formatStaff(FoodStoreStaff $staff): array
    {
        return [
            'id' => $staff->id,
            'name' => $staff->name,
            'email' => $staff->email,
            'phone' => $staff->phone,
            'role' => $staff->role?->value,
            'role_label' => $staff->role_label,
            'active' => $staff->active,
            'last_login_at' => $staff->last_login_at?->toIso8601String(),
            'branches' => $staff->branches->map(fn ($branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'branch_code' => $branch->branch_code,
            ])->values(),
        ];
    }
}
