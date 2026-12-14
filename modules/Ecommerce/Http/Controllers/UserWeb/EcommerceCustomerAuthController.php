<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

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
 * @group Ecommerce-User-Web-Auth
 *
 * Marketplace customer website auth actions (OTP, login, register, logout) for the Inertia SPA.
 * Same shared central auth controllers as the Food/Grocery/Pharmacy websites, so one session covers every module.
 */
class EcommerceCustomerAuthController extends Controller
{
    public function sendOtp(Request $request): JsonResponse
    {
        $request->validate([
            'mobile' => ['required', 'string'],
            'country_code' => ['nullable', 'string'],
        ]);

        return app(ApiLoginController::class)->mobileOtp($request);
    }

    public function verifyOtp(ValidateMobileOTPRequest $request): JsonResponse
    {
        return app(ApiLoginController::class)->validateSmsOtp($request);
    }

    public function validateMobile(Request $request): JsonResponse
    {
        $request->validate([
            'mobile' => ['required', 'string'],
        ]);

        return app(ApiUserRegistrationController::class)->validateUserMobileForLogin($request);
    }

    public function login(UserLoginRequest $request): JsonResponse
    {
        return app(WebLoginController::class)->loginSpaUser($request);
    }

    public function register(Request $request): JsonResponse
    {
        return app(WebUserRegistrationController::class)->register($request);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/ecommerce');
    }

    public function csrfToken(): JsonResponse
    {
        return response()->json(['csrf_token' => csrf_token()]);
    }
}
