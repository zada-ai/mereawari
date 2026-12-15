@php
    $appName = get_settings('app_name') ?: config('app.name');
    $resetUrl = route('password.reset.form', ['token' => $token, 'email' => $user->email]);
@endphp
<div style="font-family: 'Roboto', Arial, sans-serif; max-width: 480px; margin: 0 auto; padding: 2rem 1rem; color: #212529;">
    <h2 style="margin: 0 0 1rem; font-size: 1.25rem;">Reset your {{ $appName }} password</h2>

    <p style="font-size: 0.95rem; line-height: 1.5;">
        Hi {{ $user->name ?? $user->email }},
    </p>

    <p style="font-size: 0.95rem; line-height: 1.5;">
        We received a request to reset the password for your account. Click the button below to choose a new password.
    </p>

    <div style="margin: 1.5rem 0;">
        <a href="{{ $resetUrl }}" target="_blank"
           style="background-color: #405189; color: #fff; padding: 0.65rem 1.5rem; border-radius: 4px; text-decoration: none; font-size: 0.95rem; display: inline-block;">
            Reset Password
        </a>
    </div>

    <p style="font-size: 0.85rem; line-height: 1.5; color: #6c757d;">
        If the button doesn't work, copy and paste this link into your browser:<br>
        <a href="{{ $resetUrl }}" style="color: #405189; word-break: break-all;">{{ $resetUrl }}</a>
    </p>

    <p style="font-size: 0.85rem; line-height: 1.5; color: #6c757d;">
        If you didn't request a password reset, you can safely ignore this email.
    </p>
</div>
