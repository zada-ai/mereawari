<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Enums\FoodStoreStaffRole;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Models\FoodStoreStaff;
use Modules\FoodDelivery\Services\StoreStaffService;

/**
 * @group Food-Store-Team
 *
 * Store portal staff/team management for the store owner.
 */
class TeamController extends Controller
{
    use ResolvesStorePortal;

    /**
     * TeamController constructor.
     *
     * @param StoreStaffService $staffService
     */
    public function __construct(
        private readonly StoreStaffService $staffService
    ) {
    }

    /**
     * Render the team management index page.
     */
    public function index(): Response
    {
        $this->requireStaffManagement();

        return Inertia::render('food-delivery/store/team/index', $this->portalPageProps());
    }

    /**
     * Return staff members for the current store owner.
     */
    public function list(): JsonResponse
    {
        $this->requireStaffManagement();

        $staff = $this->staffService->listForOwner($this->portal()->owner());

        return response()->json([
            'staff' => $staff->map(fn (FoodStoreStaff $member) => $this->formatStaff($member)),
        ]);
    }

    /**
     * Return role options and branch choices for the team form.
     */
    public function meta(): JsonResponse
    {
        $this->requireStaffManagement();

        return response()->json([
            'roles' => collect(FoodStoreStaffRole::cases())->map(fn (FoodStoreStaffRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ])->values(),
            'branches' => $this->portal()->branches()->map(fn ($branch) => [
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
        $this->requireStaffManagement();

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validateStaffPayload($request);

        $staff = $this->staffService->create(
            $this->portal()->owner(),
            $validated,
            (int) auth()->id(),
        );

        return response()->json([
            'successMessage' => 'Team member added successfully.',
            'staff' => $this->formatStaff($staff),
        ], 201);
    }

    /**
     * Update a team member belonging to the current store owner.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $this->requireStaffManagement();

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $staff = $this->findOwnedStaff($id);
        $validated = $this->validateStaffPayload($request, false);

        $staff = $this->staffService->update($staff, $validated);

        return response()->json([
            'successMessage' => 'Team member updated successfully.',
            'staff' => $this->formatStaff($staff),
        ]);
    }

    /**
     * Deactivate a team member belonging to the current store owner.
     */
    public function deactivate(int $id): JsonResponse
    {
        $this->requireStaffManagement();

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $staff = $this->findOwnedStaff($id);
        $staff = $this->staffService->deactivate($staff);

        return response()->json([
            'successMessage' => 'Team member deactivated.',
            'staff' => $this->formatStaff($staff),
        ]);
    }

    /** Find a staff row owned by the current store owner or fail. */
    private function findOwnedStaff(int $id): FoodStoreStaff
    {
        return FoodStoreStaff::query()
            ->where('food_store_owner_id', $this->portal()->owner()->id)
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
     * Shape a staff model for the store portal team UI.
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
