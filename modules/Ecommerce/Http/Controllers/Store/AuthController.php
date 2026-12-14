<?php

namespace Modules\Ecommerce\Http\Controllers\Store;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceStoreStaff;

/**
 * @group Ecommerce-Store-Auth
 *
 * Store portal logout for owners and staff. Login itself is handled by the
 * shared App\Http\Controllers\StorePortal\AuthController, which delegates the
 * actual credential check to attemptPortalLogin() below (see the 'store_portal'
 * registry doc block in config/admin_modules.php).
 */
class AuthController extends Controller
{
    /**
     * Log out of the store portal and invalidate the session.
     */
    public function logout(Request $request): RedirectResponse
    {
        auth('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('store-portal.login');
    }

    /**
     * Attempt to authenticate an email/password against Ecommerce store owner/staff records.
     *
     * Returns null when the email isn't a Ecommerce store owner or staff at all, so the
     * shared multi-module login can fall through and check other modules. Returns a
     * result array as soon as a matching owner/staff record is found, whether or not
     * login itself succeeds.
     *
     * @return array{success: bool, errors?: array<string, array<int, string>>}|null
     */
    public function attemptPortalLogin(string $email, string $password, bool $remember = false): ?array
    {
        $owner = EcommerceStoreOwner::query()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->first();

        if ($owner) {
            return $this->attemptOwnerLogin($email, $password, $remember, $owner);
        }

        $staff = EcommerceStoreStaff::query()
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
     * Authenticate an active store owner against STORE_OWNER role credentials.
     *
     * @return array{success: bool, errors?: array<string, array<int, string>>}
     */
    private function attemptOwnerLogin(string $email, string $password, bool $remember, EcommerceStoreOwner $owner): array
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
    private function attemptStaffLogin(string $email, string $password, bool $remember, EcommerceStoreStaff $staff): array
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
}
