<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Enums\PharmacyStoreStaffRole;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyStoreStaff;
use Modules\Pharmacy\Services\StorePortalContext;
use Modules\Pharmacy\Services\StoreStaffService;

/**
 * @group Pharmacy-Store-Api-Team
 *
 * Store mobile staff/team management (owner-only).
 */
class TeamController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly StoreStaffService $staffService,
        private readonly StorePortalContext $portal,
    ) {
    }

    public function index(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);

        $staff = $this->staffService->listForOwner($this->portal->owner());

        return $this->success([
            'staff' => $staff->map(fn (PharmacyStoreStaff $member) => $this->formatStaff($member))->values(),
            'roles' => collect(PharmacyStoreStaffRole::cases())->map(fn (PharmacyStoreStaffRole $role) => ['value' => $role->value, 'label' => $role->label()])->values(),
            'branches' => $this->portal->branches()->map(fn ($branch) => ['id' => $branch->id, 'name' => $branch->name, 'branch_code' => $branch->branch_code])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);
        $this->denyIfDemo();

        $validated = $this->validateStaffPayload($request);
        $staff = $this->staffService->create($this->portal->owner(), $validated, (int) auth()->id());

        return response()->json(['success' => true, 'message' => 'Team member added successfully.', 'data' => ['staff' => $this->formatStaff($staff)]], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);
        $this->denyIfDemo();

        $staff = $this->findOwnedStaff($id);
        $validated = $this->validateStaffPayload($request, false);
        $staff = $this->staffService->update($staff, $validated);

        return response()->json(['success' => true, 'message' => 'Team member updated successfully.', 'data' => ['staff' => $this->formatStaff($staff)]]);
    }

    public function deactivate(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreStaff($portal);
        $this->denyIfDemo();

        $staff = $this->staffService->deactivate($this->findOwnedStaff($id));

        return response()->json(['success' => true, 'message' => 'Team member deactivated.', 'data' => ['staff' => $this->formatStaff($staff)]]);
    }

    private function findOwnedStaff(int $id): PharmacyStoreStaff
    {
        return PharmacyStoreStaff::query()->where('pharmacy_store_owner_id', $this->portal->owner()->id)->findOrFail($id);
    }

    private function validateStaffPayload(Request $request, bool $requirePassword = true): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'mobile' => 'nullable|string|max:20',
            'role' => 'required|string|in:'.implode(',', PharmacyStoreStaffRole::values()),
            'branch_ids' => 'required|array|min:1',
            'branch_ids.*' => 'integer',
            'active' => 'sometimes|boolean',
            'password' => ($requirePassword ? 'required' : 'nullable').'|string|min:6',
        ];

        return $request->validate($rules);
    }

    private function formatStaff(PharmacyStoreStaff $staff): array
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
            'branches' => $staff->branches->map(fn ($branch) => ['id' => $branch->id, 'name' => $branch->name, 'branch_code' => $branch->branch_code])->values(),
        ];
    }
}
