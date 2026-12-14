<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Api\V1\Auth\LoginController as ApiLoginController;
use App\Http\Controllers\Api\V1\Auth\Registration\UserRegistrationController as ApiUserRegistrationController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Auth\LoginController as WebLoginController;
use App\Http\Controllers\Web\Auth\Registration\UserRegistrationController as WebUserRegistrationController;
use App\Http\Requests\Auth\Registration\ValidateMobileOTPRequest;
use App\Http\Requests\Auth\UserLoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * @group Pharmacy-User-Web-Auth
 *
 * Customer pharmacy website auth actions (OTP, login, register, logout) for the Inertia SPA.
 * Mirrors FoodDelivery\Http\Controllers\UserWeb\FoodCustomerAuthController — same shared
 * central auth controllers, just a different session "module" tag and redirect.
 */
class PharmacyCustomerAuthController extends Controller
{
    /**
     * Send mobile OTP via the shared API login controller.
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $request->validate([
            'mobile' => ['required', 'string'],
            'country_code' => ['nullable', 'string'],
        ]);

        return app(ApiLoginController::class)->mobileOtp($request);
    }

    /**
     * Verify mobile OTP via the shared API login controller.
     */
    public function verifyOtp(ValidateMobileOTPRequest $request): JsonResponse
    {
        return app(ApiLoginController::class)->validateSmsOtp($request);
    }

    /**
     * Validate whether a mobile number can be used for login/registration.
     */
    public function validateMobile(Request $request): JsonResponse
    {
        $request->validate([
            'mobile' => ['required', 'string'],
        ]);

        return app(ApiUserRegistrationController::class)->validateUserMobileForLogin($request);
    }

    /**
     * Handle SPA login through the shared web login (one session across all modules).
     */
    public function login(UserLoginRequest $request): JsonResponse
    {
        return app(WebLoginController::class)->loginSpaUser($request);
    }

    /**
     * Handle customer registration via the shared web registration controller.
     */
    public function register(Request $request): JsonResponse
    {
        return app(WebUserRegistrationController::class)->register($request);
    }

    /**
     * Log out the customer web session and redirect to pharmacy home.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/pharmacy-delivery');
    }

    /**
     * Return the current CSRF token as JSON for SPA forms.
     */
    public function csrfToken(): JsonResponse
    {
        return response()->json([
            'csrf_token' => csrf_token(),
        ]);
    }
}
