<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AdminLoginRequest;
use App\Models\Languages;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\FoodStoreStaff;

/**
 * @group Food-Store-Auth
 *
 * Store portal login, language list, and logout for owners and staff.
 */
class AuthController extends Controller
{
    /**
     * Render the store portal login page, or redirect if already authenticated.
     */
    public function showLogin(): Response|RedirectResponse
    {
        if (auth()->check() && $this->hasPortalAccess(auth()->user())) {
            return redirect()->route('food-delivery.store.dashboard');
        }

        return Inertia::render('food-delivery/store/login', [
            'moduleName' => config('food-delivery.name', 'Food Delivery'),
        ]);
    }

    /**
     * Return active languages for the store portal language picker.
     */
    public function languages(): JsonResponse
    {
        return response()->json([
            'data' => Languages::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'direction', 'default_status']),
        ]);
    }

    /**
     * Authenticate a store owner or staff user for the portal.
     */
    public function login(AdminLoginRequest $request): JsonResponse
    {
        $result = $this->attemptPortalLogin($request->email, $request->password, $request->boolean('remember'));

        if ($result === null) {
            return response()->json([
                'status' => 'failed',
                'errors' => ['email' => ['These credentials do not match our records.']],
            ], 422);
        }

        if (! $result['success']) {
            return response()->json([
                'status' => 'failed',
                'errors' => $result['errors'],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'success',
        ]);
    }

    /**
     * Attempt to authenticate an email/password against Food store owner/staff records.
     *
     * Returns null when the email isn't a Food store owner or staff at all, so a
     * shared multi-module login (App\Http\Controllers\StorePortal\AuthController)
     * can fall through and check other modules. Returns a result array as soon as
     * a matching owner/staff record is found, whether or not login itself succeeds.
     *
     * @return array{success: bool, errors?: array<string, array<int, string>>}|null
     */
    public function attemptPortalLogin(string $email, string $password, bool $remember = false): ?array
    {
        $owner = FoodStoreOwner::query()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->first();

        if ($owner) {
            return $this->attemptOwnerLogin($email, $password, $remember, $owner);
        }

        $staff = FoodStoreStaff::query()
            ->with('owner')
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->where('active', true)
            ->first();

        if ($staff) {
            return $this->attemptStaffLogin($email, $password, $remember, $staff);
        }

        return null;
    }

    /**
     * Log out of the store portal and invalidate the session.
     */
    public function logout(Request $request): RedirectResponse
    {
        auth('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('food-delivery.store.login');
    }

    /**
     * Authenticate an active store owner against STORE_OWNER role credentials.
     *
     * @return array{success: bool, errors?: array<string, array<int, string>>}
     */
    private function attemptOwnerLogin(string $email, string $password, bool $remember, FoodStoreOwner $owner): array
    {
        if (! $owner->active) {
            return ['success' => false, 'errors' => ['email' => ['Your store owner account is inactive.']]];
        }

        $user = User::belongsToRole(RoleConstant::STORE_OWNER)
            ->where('email', $email)
            ->first();

        if (! $user || ! hash_check($password, $user->password)) {
            return ['success' => false, 'errors' => ['password' => ['The password you entered is incorrect.']]];
        }

        if (! $user->isActive()) {
            return ['success' => false, 'errors' => ['email' => ['Your account is disabled.']]];
        }

        Auth::guard('web')->login($user, $remember);

        return ['success' => true];
    }

    /**
     * Authenticate active staff whose linked owner account is also active.
     *
     * @return array{success: bool, errors?: array<string, array<int, string>>}
     */
    private function attemptStaffLogin(string $email, string $password, bool $remember, FoodStoreStaff $staff): array
    {
        if (! $staff->owner?->active) {
            return ['success' => false, 'errors' => ['email' => ['The store owner account linked to your profile is inactive.']]];
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! hash_check($password, $user->password)) {
            return ['success' => false, 'errors' => ['password' => ['The password you entered is incorrect.']]];
        }

        if (! $user->isActive()) {
            return ['success' => false, 'errors' => ['email' => ['Your account is disabled.']]];
        }

        Auth::guard('web')->login($user, $remember);

        $staff->update(['last_login_at' => now()]);

        return ['success' => true];
    }

    /** Whether the user is a store owner or active staff with portal access. */
    private function hasPortalAccess(User $user): bool
    {
        if ($user->hasRole(RoleConstant::STORE_OWNER)
            && FoodStoreOwner::query()->where('user_id', $user->id)->exists()) {
            return true;
        }

        return FoodStoreStaff::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            ->exists();
    }
}
