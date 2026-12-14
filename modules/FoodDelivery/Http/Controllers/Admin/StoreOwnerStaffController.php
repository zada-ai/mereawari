<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Enums\FoodStoreStaffRole;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\FoodStoreStaff;
use Modules\FoodDelivery\Services\StoreStaffService;

/**
 * @group Food-Admin-Store-Owner-Staff
 *
 * Manage staff members for a store owner in the admin panel.
 */
class StoreOwnerStaffController extends Controller
{
    /**
     * StoreOwnerStaffController constructor.
     *
     * @param StoreStaffService $staffService
     */
    public function __construct(
        private readonly StoreStaffService $staffService
    ) {
    }

    /**
     * Render the store-owner staff management Inertia page.
     */
    public function index(int $ownerId): Response
    {
        $owner = FoodStoreOwner::with('user')->findOrFail($ownerId);

        return Inertia::render('food-delivery/admin/store-owners/staff', [
            'owner' => [
                'id' => $owner->id,
                'company_name' => $owner->company_name,
                'owner_name' => $owner->owner_name,
                'email' => $owner->email,
            ],
        ]);
    }

    /**
     * JSON list of staff members for a store owner.
     */
    public function list(int $ownerId): JsonResponse
    {
        $owner = FoodStoreOwner::findOrFail($ownerId);
        $staff = $this->staffService->listForOwner($owner);

        return response()->json([
            'staff' => $staff->map(fn (FoodStoreStaff $member) => $this->formatStaff($member)),
        ]);
    }

    /**
     * JSON roles and branch options for the staff form.
     */
    public function meta(int $ownerId): JsonResponse
    {
        $owner = FoodStoreOwner::findOrFail($ownerId);

        return response()->json([
            'roles' => collect(FoodStoreStaffRole::cases())->map(fn (FoodStoreStaffRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ])->values(),
            'branches' => FoodStore::query()
                ->where('user_id', $owner->user_id)
                ->orderBy('name')
                ->get(['id', 'name', 'branch_code']),
        ]);
    }

    /**
     * Create a new staff member for a store owner.
     */
    public function store(Request $request, int $ownerId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $owner = FoodStoreOwner::findOrFail($ownerId);
        $validated = $this->validateStaffPayload($request);

        $staff = $this->staffService->create(
            $owner,
            $validated,
            (int) auth()->id(),
        );

        return response()->json([
            'successMessage' => 'Staff member added successfully.',
            'staff' => $this->formatStaff($staff),
        ], 201);
    }

    /**
     * Update an existing staff member.
     */
    public function update(Request $request, int $ownerId, int $staffId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        FoodStoreOwner::findOrFail($ownerId);
        $staff = $this->findOwnerStaff($ownerId, $staffId);
        $validated = $this->validateStaffPayload($request, false);

        $staff = $this->staffService->update($staff, $validated);

        return response()->json([
            'successMessage' => 'Staff member updated successfully.',
            'staff' => $this->formatStaff($staff),
        ]);
    }

    /**
     * Deactivate a staff member.
     */
    public function deactivate(int $ownerId, int $staffId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        FoodStoreOwner::findOrFail($ownerId);
        $staff = $this->findOwnerStaff($ownerId, $staffId);
        $staff = $this->staffService->deactivate($staff);

        return response()->json([
            'successMessage' => 'Staff member deactivated.',
            'staff' => $this->formatStaff($staff),
        ]);
    }

    /** Resolve a staff row that belongs to the given owner. */
    private function findOwnerStaff(int $ownerId, int $staffId): FoodStoreStaff
    {
        return FoodStoreStaff::query()
            ->where('food_store_owner_id', $ownerId)
            ->findOrFail($staffId);
    }

    /**
     * Validate create/update staff form payload.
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
     * Shape a staff model for JSON list/detail responses.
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
