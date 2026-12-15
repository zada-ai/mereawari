<?php

namespace App\Http\Controllers\Web\Common;

use App\Http\Controllers\Web\BaseController;
use App\Http\Requests\Common\PasswordUpdateRequest;
use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\Request;

class WebPasswordController extends BaseController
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
     * Show the "set a new password" form for a password-reset link.
     */
    public function createPassword(Request $request, $token, $email)
    {
        $user = $this->resolveUserFromEmail($email);
        $tokenValid = $user && $this->broker->tokenExists($user, $token);

        return view('common.createPassword', [
            'token' => $token,
            'email' => $email,
            'tokenValid' => $tokenValid,
        ]);
    }

    public function updatePassword(PasswordUpdateRequest $request, $token, $email)
    {
        $user = $this->resolveUserFromEmail($email);

        if (!$user || !$this->broker->tokenExists($user, $token)) {
            return back()->withErrors([
                'password' => 'The password reset token is invalid or has expired.',
            ]);
        }

        $password = $request->input('password');

        $user->forceFill(['password' => bcrypt($password)])->save();

        $this->broker->deleteToken($user);

        return redirect()
            ->route('password.reset.form', ['token' => $token, 'email' => $email])
            ->with('success', 'Your password has been updated. You can now log in from the app.');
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
