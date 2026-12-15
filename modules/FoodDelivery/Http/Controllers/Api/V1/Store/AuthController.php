<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AdminLoginRequest;
use App\Jobs\Notifications\Auth\Password\PasswordResetNotification;
use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\FoodStoreStaff;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Auth
 *
 * Sanctum login, logout, and session payload for the Rebytes Store mobile app.
 */
class AuthController extends Controller
{
    use AuthorizesStorePortal;

    /**
     * AuthController constructor.
     *
     * @param StorePortalContext $portal
     * @param PasswordBroker $broker
     */
    public function __construct(
        private readonly StorePortalContext $portal,
        private readonly PasswordBroker $broker
    ) {
    }

    /**
     * Authenticate a store owner or staff user and issue a Sanctum token.
     *
     * @bodyParam email string required Account email.
     * @bodyParam password string required Account password.
     */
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
     * Attempt a Food store-portal login and return the raw payload (no HTTP
     * envelope), or null if the email doesn't belong to any Food owner/staff
     * at all. Shared by this controller's own `login()` action and the
     * cross-module `App\Http\Controllers\Api\StorePortal\AuthController`.
     *
     * @return array{success: bool, message?: string, errors?: array}|null
     */
    public function attemptPortalLogin(string $email, string $password): ?array
    {
        $owner = FoodStoreOwner::query()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->first();

        if ($owner) {
            return $this->attemptOwnerLogin($email, $password, $owner);
        }

        $staff = FoodStoreStaff::query()
            ->with('owner')
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->where('active', true)
            ->first();

        if ($staff) {
            return $this->attemptStaffLogin($email, $password, $staff);
        }

        return null;
    }

    /**
     * Email a password-reset link for a store owner or staff account.
     *
     * Always returns success when the email format is valid to avoid account enumeration.
     * Sends mail only when the address belongs to an active store owner or staff user.
     *
     * @bodyParam email string required Account email.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $email = $validated['email'];
        $user = $this->resolveStoreUserByEmail($email);

        if ($user && $user->isActive()) {
            $this->dispatch(new PasswordResetNotification(
                $user,
                $this->broker->createToken($user)
            ));
        }

        return response()->json([
            'success' => true,
            'message' => 'If that email is registered for a store account, we sent a reset link.',
        ]);
    }

    /**
     * Revoke the current Sanctum personal access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out.',
        ]);
    }

    /**
     * Return the authenticated store actor session payload (no token).
     */
    public function me(Request $request): JsonResponse
    {
        $this->authorizeStorePortal();

        return response()->json(array_merge(
            ['success' => true],
            $this->sessionPayload($request->user())
        ));
    }

    /**
     * Resolve the User linked to a store owner or active staff email.
     */
    private function resolveStoreUserByEmail(string $email): ?User
    {
        $owner = FoodStoreOwner::query()
            ->with('user')
            ->where('active', true)
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->first();

        if ($owner?->user) {
            return $owner->user;
        }

        $staff = FoodStoreStaff::query()
            ->with('user')
            ->where('active', true)
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->whereHas('owner', fn ($query) => $query->where('active', true))
            ->first();

        return $staff?->user;
    }

    /**
     * Authenticate an active store owner against STORE_OWNER role credentials.
     *
     * @return array{success: bool, message?: string, errors?: array}
     */
    private function attemptOwnerLogin(string $email, string $password, FoodStoreOwner $owner): array
    {
        if (! $owner->active) {
            return [
                'success' => false,
                'message' => 'Your store owner account is inactive.',
                'errors' => ['email' => ['Your store owner account is inactive.']],
            ];
        }

        $user = User::belongsToRole(RoleConstant::STORE_OWNER)
            ->where('email', $email)
            ->first();

        if (! $user || ! hash_check($password, $user->password)) {
            return [
                'success' => false,
                'message' => 'The password you entered is incorrect.',
                'errors' => ['password' => ['The password you entered is incorrect.']],
            ];
        }

        if (! $user->isActive()) {
            return [
                'success' => false,
                'message' => 'Your account is disabled.',
                'errors' => ['email' => ['Your account is disabled.']],
            ];
        }

        return $this->tokenPayload($user);
    }

    /**
     * Authenticate active staff whose linked owner account is also active.
     *
     * @return array{success: bool, message?: string, errors?: array}
     */
    private function attemptStaffLogin(string $email, string $password, FoodStoreStaff $staff): array
    {
        if (! $staff->owner?->active) {
            return [
                'success' => false,
                'message' => 'The store owner account linked to your profile is inactive.',
                'errors' => ['email' => ['The store owner account linked to your profile is inactive.']],
            ];
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! hash_check($password, $user->password)) {
            return [
                'success' => false,
                'message' => 'The password you entered is incorrect.',
                'errors' => ['password' => ['The password you entered is incorrect.']],
            ];
        }

        if (! $user->isActive()) {
            return [
                'success' => false,
                'message' => 'Your account is disabled.',
                'errors' => ['email' => ['Your account is disabled.']],
            ];
        }

        $staff->update(['last_login_at' => now()]);

        return $this->tokenPayload($user);
    }

    /**
     * Issue a Sanctum token and return the store session payload.
     *
     * @return array{success: true, access_token: string, token_type: string, user: array, actor: array, store: ?array, branches: array, capabilities: array, access_level: string}
     */
    private function tokenPayload(User $user): array
    {
        Auth::setUser($user);

        $token = $user->createToken('store-app')->plainTextToken;

        return array_merge(
            [
                'success' => true,
                'access_token' => $token,
                'token_type' => 'Bearer',
            ],
            $this->sessionPayload($user)
        );
    }

    /**
     * Build the shared login/me payload from StorePortalContext.
     *
     * @return array{user: array, actor: array, store: ?array, branches: array, capabilities: array, access_level: string}
     */
    private function sessionPayload(User $user): array
    {
        $actor = $this->portal->actor();
        $store = $this->portal->currentStore();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
            ],
            'actor' => [
                'type' => $actor->type,
                'role_label' => $actor->roleLabel(),
                'staff_role' => $actor->staffRole()?->value,
            ],
            'store' => $store ? $this->formatStore($store) : null,
            'branches' => $this->portal->branches()
                ->map(fn (FoodStore $branch) => $this->formatStore($branch))
                ->values()
                ->all(),
            'capabilities' => [
                'can_manage_orders' => $this->portal->canManageOrders(),
                'can_manage_menu' => $this->portal->canManageMenu(),
                'can_use_pos' => $this->portal->canUsePos(),
                'can_manage_staff' => $this->portal->canManageStaff(),
                'can_view_reports' => $this->portal->canViewReports(),
                'can_manage_promos' => $this->portal->canManagePromos(),
                'can_manage_branch_profile' => $this->portal->canManageBranchProfile(),
                'can_manage_owner_documents' => $this->portal->canManageOwnerDocuments(),
                'can_manage_branch_documents' => $this->portal->canManageBranchDocuments(),
                'can_edit_payout' => $this->portal->canEditPayout(),
            ],
            'access_level' => $this->portal->accessLevel(),
            // Seconds-based countdown for New orders (matches store portal orderAutoCancelMins).
            'order_auto_cancel_mins' => max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1),
        ];
    }

    /**
     * Shape a FoodStore row for mobile clients.
     *
     * @return array<string, mixed>
     */
    private function formatStore(FoodStore $store): array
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
            'phone' => $store->phone,
            'email' => $store->email,
            'address' => $store->address,
            'city' => $store->city,
            'currency_code' => $store->serviceLocation?->currency_code ?? get_settings('currency_code'),
            'currency_symbol' => $store->serviceLocation?->currency_symbol ?? get_settings('currency_symbol'),
        ];
    }
}
