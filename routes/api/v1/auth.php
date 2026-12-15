<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\Password\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\Registration\UserRegistrationController;
use App\Http\Controllers\Api\V1\Auth\Registration\DriverSignupController;
use App\Http\Controllers\Api\V1\Auth\Registration\ReferralController;

Route::middleware('throttle:120,1')->group(function () {

    // OTP for login
    Route::post('mobile-otp', [LoginController::class, 'mobileOtp'])->middleware('throttle:5,1');
    Route::post('validate-otp', [LoginController::class, 'validateSmsOtp'])->middleware('throttle:10,1');
    // Firebase phone-auth: the ID token is verified server-side before the mobile is marked verified
    Route::post('verify-firebase-otp', [LoginController::class, 'verifyFirebaseOtp'])->middleware('throttle:10,1');

    /**
     * Login Routes
     */
    Route::post('user/login', [LoginController::class, 'loginUser']);
    Route::post('driver/login', [LoginController::class, 'loginDriver']);
    Route::post('user/social/{provider}', [LoginController::class, 'socialLoginOrSignupUser']);

    // Firebase Realtime Database session: custom token carrying this account's role / ids (see rules)
    Route::post('firebase/token', [\App\Http\Controllers\FirebaseTokenController::class, '__invoke'])
        ->middleware(['auth:sanctum', 'throttle:30,1']);

    // Logout
    Route::post('logout', [LoginController::class, 'logout'])
        ->middleware(['auth:sanctum', 'throttle:10,1']);

    // Reset password (mobile check)
    Route::post('reset-password', [PasswordResetController::class, 'validateUserMobileIsExistForForgetPassword'])->middleware('throttle:10,1');

    /**
     * Registration Routes
     */
    Route::group([], function () {

        // User Registration
        Route::post('user/register', [UserRegistrationController::class, 'register']);
        Route::post('user/validate-mobile', [UserRegistrationController::class, 'validateUserMobile']);
        Route::post('user/validate-mobile-for-login', [UserRegistrationController::class, 'validateUserMobileForLogin']);

        // Reset Password
        Route::post('user/update-password', [UserRegistrationController::class, 'updatePassword'])->middleware('throttle:5,1');
        Route::post('driver/update-password', [DriverSignupController::class, 'updatePassword'])->middleware('throttle:5,1');

        // Driver Registration
        Route::post('driver/register', [DriverSignupController::class, 'register']);
        Route::post('driver/validate-mobile', [DriverSignupController::class, 'validateDriverMobile']);
        Route::post('driver/validate-mobile-for-login', [DriverSignupController::class, 'validateDriverMobileForLogin']);

        // OTP for registration
        Route::post('user/register/send-otp', [UserRegistrationController::class, 'sendOTP'])->middleware('throttle:5,1');

        // Owner Registration
        Route::post('owner/register', [DriverSignupController::class, 'ownerRegister']);

        // Referral Updates
        Route::post('update/user/referral', [ReferralController::class, 'updateUserReferral'])
            ->middleware(['auth:sanctum', 'throttle:10,1']);

        Route::post('update/driver/referral', [ReferralController::class, 'updateDriverReferral'])
            ->middleware(['auth:sanctum', 'throttle:10,1']);

        // Get Referral Code
        Route::get('get/referral', [ReferralController::class, 'index'])
            ->middleware(['auth:sanctum', 'throttle:10,1']);

        // Email OTP
        Route::post('send-mail-otp', [UserRegistrationController::class, 'sendMailOTP'])->middleware('throttle:5,1');
        Route::post('validate-email-otp', [UserRegistrationController::class, 'validateEmailOTP'])->middleware('throttle:10,1');

        // Validate registration OTP
        Route::post('user/register/validate-otp', [UserRegistrationController::class, 'validateOTP'])->middleware('throttle:10,1');

        // NOTE: there is intentionally no public admin registration route. Staff/admin accounts
        // are created from the authenticated admin panel (permission-gated) only.
    });

    /**
     * Password Routes
     */
    Route::prefix('password')->group(function () {

        Route::post('forgot', [PasswordResetController::class, 'forgotPassword']);
        Route::post('validate-token', [PasswordResetController::class, 'validateToken']);
        Route::post('reset', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');
    });

    // Additional routes (commented)
    // Route::post('kudi/{mobile}/{otp}/{code}', [LoginController::class, 'enable_kudi']);
});
