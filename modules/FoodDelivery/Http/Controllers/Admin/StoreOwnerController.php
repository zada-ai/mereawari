<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Base\Constants\Auth\Role;
use App\Base\Constants\Masters\DriverDocumentStatus;
use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\User;
use App\Transformers\CountryTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\BuildsDocumentStats;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\StoreOwnerDocument;
use Modules\FoodDelivery\Models\StoreOwnerNeededDocument;

/**
 * @group Food-Admin-Store-Owners
 *
 * Manage restaurant store owners in the admin panel.
 */
class StoreOwnerController extends Controller
{
    use BuildsDocumentStats;

    /**
     * Render the all-store-owners list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/admin/store-owners/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the pending-approval store owners list Inertia page.
     */
    public function pendingIndex(): Response
    {
        return Inertia::render('food-delivery/admin/pending-store-owners/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the approved store owners list Inertia page.
     */
    public function approvedIndex(): Response
    {
        return Inertia::render('food-delivery/admin/approved-store-owners/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the store owner detail Inertia page.
     */
    public function show(int $id): Response
    {
        $owner = FoodStoreOwner::with(['user', 'stores.cuisines', 'stores.serviceLocation', 'stores.zone'])
            ->findOrFail($id);

        return Inertia::render('food-delivery/admin/store-owners/show', [
            'owner' => $owner,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create-store-owner form Inertia page.
     */
    public function create(): Response
    {
        return Inertia::render('food-delivery/admin/store-owners/create', $this->formOptions());
    }

    /**
     * Render the edit-store-owner form Inertia page.
     */
    public function edit(int $id): Response
    {
        $owner = FoodStoreOwner::with('user')->findOrFail($id);

        return Inertia::render('food-delivery/admin/store-owners/create', array_merge($this->formOptions($owner), [
            'owner' => $owner,
        ]));
    }

    /**
     * Paginated JSON list of store owners with optional filters and document stats.
     */
    public function list(Request $request): JsonResponse
    {
        $query = FoodStoreOwner::query()
            ->with('user')
            ->withCount('stores')
            ->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%')
                            ->orWhere('mobile', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        if ($request->filled('approve')) {
            $query->where('approve', (int) $request->input('approve') === 1);
        }

        if ($request->input('queue') === 'pending') {
            $query->where('approve', false)->where('status', '!=', 'suspended');
        }

        if ($request->input('queue') === 'approved') {
            $query->where('approve', true);
        }

        if ($workflowStatus = $request->input('workflow_status')) {
            $query->where('status', $workflowStatus);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);
        $items = collect($results->items())
            ->map(fn (FoodStoreOwner $owner) => $this->attachOwnerDocumentStats($owner))
            ->values()
            ->all();

        return response()->json([
            'results' => $items,
            'paginator' => $results,
        ]);
    }

    /**
     * Attempt to approve a store owner after required document checks.
     */
    public function tryApprove(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $owner = FoodStoreOwner::with('user')->findOrFail($id);

        if (! $this->ownerRequiredDocumentsApproved($owner)) {
            return response()->json(['data' => 'uploaddocument']);
        }

        $owner->update(['approve' => true, 'status' => 'approved']);
        $owner->user?->update(['approve' => 1, 'reason' => null]);

        return response()->json([
            'status' => 'success',
            'successMessage' => 'Store owner approved successfully.',
        ]);
    }

    /**
     * Create a new store owner user and profile.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'required|string|min:8|max:20',
            'password' => 'required|string|min:6',
            'country' => 'required|integer|exists:countries,id',
            'company_name' => 'nullable|string|max:255',
        ]);

        if ($this->mobileExists($validated['mobile'])) {
            return response()->json(['errors' => ['mobile' => ['Mobile number already exists.']]], 422);
        }

        if (! empty($validated['email']) && $this->emailExists($validated['email'])) {
            return response()->json(['errors' => ['email' => ['Email already exists.']]], 422);
        }

        $owner = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'mobile' => $validated['mobile'],
                'country' => $validated['country'],
                'password' => bcrypt($validated['password']),
                'active' => true,
            ]);

            $user->attachRole(Role::STORE_OWNER);

            return FoodStoreOwner::create([
                'user_id' => $user->id,
                'company_name' => $validated['company_name'] ?? null,
                'approve' => (int) get_settings('food_auto_approve_store_owner') === 1,
                'active' => true,
                'status' => (int) get_settings('food_auto_approve_store_owner') === 1 ? 'approved' : 'pending',
            ]);
        });

        return response()->json([
            'successMessage' => 'Store owner created successfully.',
            'owner' => $owner->load('user'),
        ], 201);
    }

    /**
     * Update an existing store owner user and profile.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $owner = FoodStoreOwner::with('user')->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'required|string|min:8|max:20',
            'password' => 'nullable|string|min:6',
            'country' => 'required|integer|exists:countries,id',
            'company_name' => 'nullable|string|max:255',
        ]);

        if ($this->mobileExists($validated['mobile'], $owner->user_id)) {
            return response()->json(['errors' => ['mobile' => ['Mobile number already exists.']]], 422);
        }

        if (! empty($validated['email']) && $this->emailExists($validated['email'], $owner->user_id)) {
            return response()->json(['errors' => ['email' => ['Email already exists.']]], 422);
        }

        DB::transaction(function () use ($owner, $validated) {
            $userData = [
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'mobile' => $validated['mobile'],
                'country' => $validated['country'],
            ];

            if (! empty($validated['password'])) {
                $userData['password'] = bcrypt($validated['password']);
            }

            $owner->user->update($userData);
            $owner->update(['company_name' => $validated['company_name'] ?? null]);
        });

        return response()->json([
            'successMessage' => 'Store owner updated successfully.',
            'owner' => $owner->fresh('user'),
        ], 201);
    }

    /**
     * Delete a store owner and their user account.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $owner = FoodStoreOwner::with('user')->findOrFail($id);

        DB::transaction(function () use ($owner) {
            $owner->delete();
            $owner->user?->delete();
        });

        return response()->json([
            'successMessage' => 'Store owner deleted successfully.',
        ]);
    }

    /**
     * Toggle store owner active/approve status or suspend the owner.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_store_owners,id',
            'field' => 'required|string|in:active,approve,suspend',
            'status' => 'required_if:field,active,approve|boolean',
        ]);

        $owner = FoodStoreOwner::with('user')->findOrFail($validated['id']);

        if ($validated['field'] === 'suspend') {
            $owner->update([
                'status' => 'suspended',
                'active' => false,
                'approve' => false,
            ]);
            $owner->user?->update(['approve' => 0]);

            return response()->json([
                'successMessage' => 'Store owner suspended successfully.',
            ]);
        }

        if ($validated['field'] === 'approve' && $validated['status']) {
            if (! $this->ownerRequiredDocumentsApproved($owner)) {
                return response()->json([
                    'alertMessage' => 'All required owner documents must be uploaded and approved first.',
                ], 422);
            }
        }

        $owner->{$validated['field']} = $validated['status'];

        if ($validated['field'] === 'approve') {
            $owner->status = $validated['status'] ? 'approved' : 'pending';
            $owner->user?->update(['approve' => $validated['status'] ? 1 : 0]);
        }

        $owner->save();

        return response()->json([
            'successMessage' => 'Store owner status updated successfully.',
        ]);
    }

    /**
     * Check whether a mobile number is already used by a store owner.
     */
    public function checkMobile(string $mobile, ?int $userId = null): JsonResponse
    {
        return response()->json(['exists' => $this->mobileExists($mobile, $userId)]);
    }

    /**
     * Check whether an email is already used by a store owner.
     */
    public function checkEmail(string $email, ?int $userId = null): JsonResponse
    {
        return response()->json(['exists' => $this->emailExists($email, $userId)]);
    }

    /** Shared country options for create/edit forms. */
    private function formOptions(?FoodStoreOwner $owner = null): array
    {
        $countries = fractal(Country::active()->get(), new CountryTransformer);
        $result = json_decode($countries->toJson(), true);
        $defaultCountry = Country::active()
            ->where('code', get_settings('default_country_code_for_mobile_app'))
            ->first();

        $countryId = $owner?->user?->country ?? $defaultCountry?->id;

        return [
            'countries' => $result['data'] ?? [],
            'default_dial_code' => $defaultCountry?->dial_code,
            'default_country_id' => $countryId ?? $defaultCountry?->id,
            'default_flag' => $defaultCountry?->flag,
            'app_for' => env('APP_FOR'),
        ];
    }

    /** Whether another store-owner user already has this mobile. */
    private function mobileExists(string $mobile, ?int $exceptUserId = null): bool
    {
        $query = User::belongsToRole(Role::STORE_OWNER)->where('mobile', $mobile);

        if ($exceptUserId) {
            $query->where('id', '!=', $exceptUserId);
        }

        return $query->exists();
    }

    /** Whether every required owner document is uploaded and approved. */
    private function ownerRequiredDocumentsApproved(FoodStoreOwner $owner): bool
    {
        $requiredIds = StoreOwnerNeededDocument::query()
            ->where('active', true)
            ->where('is_required', true)
            ->pluck('id');

        if ($requiredIds->isEmpty()) {
            return true;
        }

        $approvedCount = StoreOwnerDocument::query()
            ->where('user_id', $owner->user_id)
            ->whereIn('document_id', $requiredIds)
            ->where('document_status', DriverDocumentStatus::UPLOADED_AND_APPROVED)
            ->count();

        return $approvedCount === $requiredIds->count();
    }

    /** Whether another store-owner user already has this email. */
    private function emailExists(string $email, ?int $exceptUserId = null): bool
    {
        if ($email === '') {
            return false;
        }

        $query = User::belongsToRole(Role::STORE_OWNER)->where('email', $email);

        if ($exceptUserId) {
            $query->where('id', '!=', $exceptUserId);
        }

        return $query->exists();
    }
}
