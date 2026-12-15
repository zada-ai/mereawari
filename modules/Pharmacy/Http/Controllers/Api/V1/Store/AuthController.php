<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Store;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AdminLoginRequest;
use App\Jobs\Notifications\Auth\Password\PasswordResetNotification;
use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreStaff;
use Modules\Pharmacy\Services\StorePortalContext;

/**
 * @group Pharmacy-Store-Api-Auth
 *
 * Sanctum login, logout, and session payload for the Pharmacy store mobile app.
 */
class AuthController extends Controller
{
    use AuthorizesStorePortal;

    public function __construct(
        private readonly StorePortalContext $portal,
        private readonly PasswordBroker $broker,
    ) {
    }

    public function login(AdminLoginRequest $request): JsonResponse
    {
        $result = $this->attemptPortalLogin($request->email, $request->password);

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => 'These credentials do not match our records.',
                'errors' => ['email' => ['These credentials do not match our records.']],
            ], 422);
        }

        if (! $result['success']) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    /**
     * Attempt a Pharmacy store-portal login and return the raw payload (no HTTP
     * envelope), or null if the email doesn't belong to any Pharmacy owner/staff
     * at all. Shared by this controller's own `login()` action and the
     * cross-module `App\Http\Controllers\Api\StorePortal\AuthController`.
     *
     * @return array{success: bool, message?: string, errors?: array}|null
     */
    public function attemptPortalLogin(string $email, string $password): ?array
    {
        $owner = PharmacyStoreOwner::query()->whereHas('user', fn ($query) => $query->where('email', $email))->first();
        if ($owner) {
            return $this->attemptOwnerLogin($email, $password, $owner);
        }

        $staff = PharmacyStoreStaff::query()
            ->with('owner')
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->where('active', true)
            ->first();

        if ($staff) {
            return $this->attemptStaffLogin($email, $password, $staff);
        }

        return null;
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => 'required|email|max:255']);
        $user = $this->resolveStoreUserByEmail($validated['email']);

        if ($user && $user->isActive()) {
            $this->dispatch(new PasswordResetNotification($user, $this->broker->createToken($user)));
        }

        return response()->json(['success' => true, 'message' => 'If that email is registered for a store account, we sent a reset link.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['success' => true, 'message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        $this->authorizeStorePortal();

        return response()->json(array_merge(['success' => true], $this->sessionPayload($request->user())));
    }

    private function resolveStoreUserByEmail(string $email): ?User
    {
        $owner = PharmacyStoreOwner::query()
            ->with('user')
            ->where('active', true)
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->first();

        if ($owner?->user) {
            return $owner->user;
        }

        $staff = PharmacyStoreStaff::query()
            ->with('user')
            ->where('active', true)
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->whereHas('owner', fn ($query) => $query->where('active', true))
            ->first();

        return $staff?->user;
    }

    /**
     * @return array{success: bool, message?: string, errors?: array}
     */
    private function attemptOwnerLogin(string $email, string $password, PharmacyStoreOwner $owner): array
    {
        if (! $owner->active) {
            return ['success' => false, 'message' => 'Your store owner account is inactive.', 'errors' => ['email' => ['Your store owner account is inactive.']]];
        }

        $user = User::belongsToRole(RoleConstant::STORE_OWNER)->where('email', $email)->first();

        if (! $user || ! hash_check($password, $user->password)) {
            return ['success' => false, 'message' => 'The password you entered is incorrect.', 'errors' => ['password' => ['The password you entered is incorrect.']]];
        }

        if (! $user->isActive()) {
            return ['success' => false, 'message' => 'Your account is disabled.', 'errors' => ['email' => ['Your account is disabled.']]];
        }

        return $this->tokenPayload($user);
    }

    /**
     * @return array{success: bool, message?: string, errors?: array}
     */
    private function attemptStaffLogin(string $email, string $password, PharmacyStoreStaff $staff): array
    {
        if (! $staff->owner?->active) {
            return ['success' => false, 'message' => 'The store owner account linked to your profile is inactive.', 'errors' => ['email' => ['The store owner account linked to your profile is inactive.']]];
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! hash_check($password, $user->password)) {
            return ['success' => false, 'message' => 'The password you entered is incorrect.', 'errors' => ['password' => ['The password you entered is incorrect.']]];
        }

        if (! $user->isActive()) {
            return ['success' => false, 'message' => 'Your account is disabled.', 'errors' => ['email' => ['Your account is disabled.']]];
        }

        $staff->update(['last_login_at' => now()]);

        return $this->tokenPayload($user);
    }

    /**
     * @return array{success: true, access_token: string, token_type: string}
     */
    private function tokenPayload(User $user): array
    {
        Auth::setUser($user);
        $token = $user->createToken('pharmacy-store-app')->plainTextToken;

        return array_merge(
            ['success' => true, 'access_token' => $token, 'token_type' => 'Bearer'],
            $this->sessionPayload($user)
        );
    }

    /**
     * @return array{user: array, actor: array, store: ?array, branches: array, capabilities: array, access_level: string}
     */
    private function sessionPayload(User $user): array
    {
        $actor = $this->portal->actor();
        $store = $this->portal->currentStore();

        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'mobile' => $user->mobile],
            'actor' => ['type' => $actor->type, 'role_label' => $actor->roleLabel(), 'staff_role' => $actor->staffRole()?->value],
            'store' => $store ? $this->formatStore($store) : null,
            'branches' => $this->portal->branches()->map(fn (PharmacyStore $branch) => $this->formatStore($branch))->values()->all(),
            'capabilities' => [
                'can_manage_orders' => $this->portal->canManageOrders(),
                'can_use_pos' => $this->portal->canUsePos(),
                'can_manage_inventory' => $this->portal->canManageInventory(),
                'can_manage_promos' => $this->portal->canManagePromos(),
                'can_manage_staff' => $this->portal->canManageStaff(),
                'can_view_reports' => $this->portal->canViewReports(),
                'can_manage_branch_profile' => $this->portal->canManageBranchProfile(),
                'can_manage_owner_documents' => $this->portal->canManageOwnerDocuments(),
                'can_manage_branch_documents' => $this->portal->canManageBranchDocuments(),
                'can_edit_payout' => $this->portal->canEditPayout(),
                'can_verify_prescriptions' => $this->portal->canVerifyPrescriptions(),
            ],
            'access_level' => $this->portal->accessLevel(),
            'order_auto_cancel_mins' => max((int) (get_settings('pharmacy_order_auto_cancel_mins') ?: 15), 1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStore(PharmacyStore $store): array
    {
        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'branch_code' => $store->branch_code,
            'approve' => (bool) $store->approve,
            'active' => (bool) $store->active,
            'is_open' => (bool) $store->is_open,
            'status' => $store->status,
            'address' => $store->address,
            'city' => $store->city,
            'currency_code' => $store->serviceLocation?->currency_code ?? get_settings('currency_code'),
            'currency_symbol' => $store->serviceLocation?->currency_symbol ?? get_settings('currency_symbol'),
        ];
    }
}
