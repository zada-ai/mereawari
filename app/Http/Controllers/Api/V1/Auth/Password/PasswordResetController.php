<?php

namespace App\Http\Controllers\Api\V1\Auth\Password;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Auth\Password\ForgotPasswordRequest;
use App\Http\Requests\Auth\Password\ResetPasswordRequest;
use App\Http\Requests\Auth\Password\ValidateResetTokenRequest;
use App\Jobs\Notifications\Auth\Password\PasswordResetNotification;
use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use App\Mail\ForgotPasswordMail;
use Illuminate\Support\Facades\Mail;
use App\Services\Auth\OtpVerificationService;
use App\Base\Constants\Auth\Role;

/**
 * @group Password-Reset
 *
 * APIs for Email-Management
 */
class PasswordResetController extends ApiController
{
    /**
     * The user model instance.
     *
     * @var \App\Models\User
     */
    protected $user;

    /**
     * The password broker instance.
     *
     * @var \Illuminate\Contracts\Auth\PasswordBroker
     */
    protected $broker;

    /**
     * PasswordResetController constructor.
     *
     * @param \App\Models\User $user
     * @param \Illuminate\Contracts\Auth\PasswordBroker $broker
     */
    public function __construct(User $user, PasswordBroker $broker)
    {
        $this->user = $user;
        $this->broker = $broker;
    }

    /**
     * Send the password reset email to the user.
     *
     * @param \App\Http\Requests\Auth\Password\ForgotPasswordRequest $request
     * @return \Illuminate\Http\JsonResponse
     * @bodyParam email email required email of the user entered
     * @response {"success":true,"message":"success"}
     */
    public function forgotPassword(ForgotPasswordRequest $request)
    {
        if ($request->has('email')) {
            $email = $request->input('email');

            $user = $this->resolveUserFromEmail($email);
        }

        if ($request->has('mobile')) {
            $mobile = $request->input('mobile');

            $user = $this->resolveUserFromMobile($mobile);
        }

        if (!$request->has('mobile')&&!$request->has('email')) {
            return $this->respondBadRequest('Input Params could be mismatched.');
        }

        if (!$user) {
            $this->throwCustomValidationException("We can't find a user with that email address.", 'email');
        }

        if (!$user->isActive()) {
            $this->throwAccountDisabledException('email');
        }

        if ($request->has('email')) {
            $this->dispatch(new PasswordResetNotification($user, $this->broker->createToken($user)));

            return $this->respondSuccess();
        }
    }

    /**
     * Validate the password reset token.
     *
     * @param *\App\Http\Requests\Auth\Password\ValidateResetTokenRequest $request
     * @return \Illuminate\Http\JsonResponse
     * @bodyParam token string required token of the email
     * @bodyParam email string required email of the user entered
     * @response {"success":true,"message":"success"}
     */
    public function validateToken(ValidateResetTokenRequest $request)
    {
        $token = $request->input('token');
        $email = $request->input('email');

        $this->validateResetToken($email, $token);

        return $this->respondSuccess();
    }

    /**
    * Validate the password reset token and update the password.
    * @bodyParam mobile number required number of the user entered
    * @bodyParam role required string of the user entered
    * @param \App\Http\Requests\Auth\Password\ResetPasswordRequest $request
    * @return \Illuminate\Http\JsonResponse
    * @response {"success":true,"message":"reset-success"}
    */
    public function reset(ResetPasswordRequest $request)
    {
        $password = $request->input('password');
        $user = null;

        if ($request->filled('email') && $request->filled('token')) {
            $user = $this->validateResetToken($request->input('email'), $request->input('token'));
        } elseif ($request->filled('mobile') && $request->filled('role')) {
            // Only customer-facing roles may be reset by mobile + OTP; staff/admin accounts never.
            if (!in_array($request->role, [Role::USER, Role::DRIVER, Role::OWNER], true)) {
                return $this->respondBadRequest('input_params_mismatched');
            }

            $mobile = (string) $request->input('mobile');

            // The caller must have proven ownership of this mobile (OTP / Firebase token).
            if (!app(OtpVerificationService::class)->verifyMobileForRequest($request, $mobile)) {
                $this->throwCustomValidationException('The otp provided is invalid.', 'otp');
            }

            $user = $this->resolveUserFromMobile($mobile, $request->role);
        } else {
            return $this->respondBadRequest('input_params_mismatched');
        }

        if (!$user) {
            $this->throwCustomValidationException('User not found.', 'mobile');
        }

        $user->forceFill([
            'password' => bcrypt($password),
            'remember_token' => null,
        ])->save();

        $user->tokens()->delete();

        if ($request->filled('email') && $request->filled('token')) {
            $this->broker->deleteToken($user);
        }

        return $this->respondSuccess(null, 'reset-success');
    }

    /**
     * Validate the email, token and return the user.
     *
     * @param string $email
     * @param string $token
     * @return \App\Models\User
     */
    protected function validateResetToken($email, $token)
    {
        $user = $this->resolveUserFromEmail($email);

        if (!$user || !$this->broker->tokenExists($user, $token)) {
            $this->throwCustomValidationException(
                'The password reset token is invalid or has expired.',
                'email'
            );
        }

        return $user;
    }

    /**
     * Resolve the user from their mobile number for a particular (customer-facing) role.
     *
     * @param string $mobile
     * @param string|null $role
     * @return \App\Models\User|null
     */
    protected function resolveUserFromMobile($mobile, $role = null)
    {
        $query = $role
            ? $this->user->belongsToRole($role)
            : $this->user->doesNotBelongToRole($this->rolesUsingUsername());

        return $query->where('mobile', $mobile)->first();
    }

    /**
     * Resolve the user from their email.
     *
     * @param string $email
     * @return \App\Models\User|null
     */
    protected function resolveUserFromEmail($email)
    {
        return $this->user->doesNotBelongToRole($this->rolesUsingUsername())
            ->where('email', $email)
            ->first();
    }
}
