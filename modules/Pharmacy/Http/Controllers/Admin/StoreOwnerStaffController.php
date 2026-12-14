<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Enums\PharmacyStoreStaffRole;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreStaff;
use Modules\Pharmacy\Services\StoreStaffService;

/**
 * @group Pharmacy-Admin-Store-Owner-Staff
 *
 * Manage staff members for a pharmacy store owner in the admin panel.
 */
class StoreOwnerStaffController extends Controller
{
    public function __construct(
        private readonly StoreStaffService $staffService
    ) {
    }

    /**
     * Render the store-owner staff management Inertia page.
     */
    public function index(int $ownerId): Response
    {
        $owner = PharmacyStoreOwner::with('user')->findOrFail($ownerId);

        return Inertia::render('pharmacy-delivery/admin/store-owners/staff', [
            'owner' => [
                'id' => $owner->id,
                'company_name' => $owner->company_name,
                'owner_name' => $owner->user?->name,
                'email' => $owner->user?->email,
            ],
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * JSON list of staff members for a store owner.
     */
    public function list(int $ownerId): JsonResponse
    {
        $owner = PharmacyStoreOwner::findOrFail($ownerId);
        $staff = $this->staffService->listForOwner($owner);

        return response()->json([
            'staff' => $staff->map(fn (PharmacyStoreStaff $member) => $this->formatStaff($member)),
        ]);
    }

    /**
     * JSON roles and branch options for the staff form.
     */
    public function meta(int $ownerId): JsonResponse
    {
        $owner = PharmacyStoreOwner::findOrFail($ownerId);

        return response()->json([
            'roles' => collect(PharmacyStoreStaffRole::cases())->map(fn (PharmacyStoreStaffRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ])->values(),
            'branches' => PharmacyStore::query()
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

        $owner = PharmacyStoreOwner::findOrFail($ownerId);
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

        PharmacyStoreOwner::findOrFail($ownerId);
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

        PharmacyStoreOwner::findOrFail($ownerId);
        $staff = $this->findOwnerStaff($ownerId, $staffId);
        $staff = $this->staffService->deactivate($staff);

        return response()->json([
            'successMessage' => 'Staff member deactivated.',
            'staff' => $this->formatStaff($staff),
        ]);
    }

    /** Resolve a staff row that belongs to the given owner. */
    private function findOwnerStaff(int $ownerId, int $staffId): PharmacyStoreStaff
    {
        return PharmacyStoreStaff::query()
            ->where('pharmacy_store_owner_id', $ownerId)
            ->findOrFail($staffId);
    }

    /**
     * @return array<string, mixed>
     */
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
        ];

        $rules['password'] = $requirePassword ? 'required|string|min:6' : 'nullable|string|min:6';

        return $request->validate($rules);
    }

    /**
     * @return array<string, mixed>
     */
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
            'branches' => $staff->branches->map(fn ($branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'branch_code' => $branch->branch_code,
            ])->values(),
        ];
    }
}
