<?php

namespace App\Services\Auth;

use App\Models\MailOtp;
use App\Models\MobileOtp;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Single server-side authority for "was this mobile / email really proven by its owner?".
 *
 * Every flow that grants an identity (login, registration, social sign-up, password reset)
 * must call consumeVerified*() / verifyMobileForRequest() instead of trusting the client.
 *
 * Lifecycle: issue*() -> confirm*() (marks the row verified) -> consumeVerified*() (single use).
 */
class OtpVerificationService
{
    /** Minutes an issued, not yet confirmed OTP may be entered. */
    const OTP_TTL_MINUTES = 10;

    /** Minutes a confirmed OTP may still be exchanged for a login/registration/reset. */
    const VERIFIED_TTL_MINUTES = 15;

    /** Wrong guesses allowed per issued OTP before it is invalidated. */
    const MAX_ATTEMPTS = 5;

    /**
     * Fixed-code "test OTP" mode for demos / QA without an SMS gateway.
     *
     * Still goes through issue -> confirm -> consume, so the server verifies the code itself;
     * the client can no longer skip verification. Opt-in via OTP_TEST_MODE=true (never enable on a
     * live site: anyone can then sign in as any mobile number with 123456).
     */
    public static function testModeEnabled(): bool
    {
        return filter_var(env('OTP_TEST_MODE', false), FILTER_VALIDATE_BOOLEAN)
            || (config('app.env') !== 'production' && env('APP_FOR') === 'demo');
    }

    public function generateCode(): string
    {
        if (self::testModeEnabled()) {
            return '123456';
        }

        return (string) random_int(100000, 999999);
    }

    /* ---------------------------------------------------------------- mobile */

    public function issueMobile(string $mobile): string
    {
        $otp = $this->generateCode();

        $row = MobileOtp::query()->firstOrNew(['mobile' => $mobile]);
        $row->otp = $otp;
        $row->verified = false;
        $row->save();
        $row->touch();

        Cache::forget($this->attemptKey('mobile', $mobile));

        return $otp;
    }

    public function confirmMobile(string $mobile, string $otp): bool
    {
        $row = MobileOtp::query()->where('mobile', $mobile)->first();

        return $this->confirmRow($row, 'mobile', $mobile, $otp);
    }

    /**
     * Confirm the OTP carried by the row that was handed out under $uuid (older apps).
     */
    public function mobileForVerifiedUuid(string $uuid): ?string
    {
        $row = MobileOtp::query()->find($uuid);

        if ($row && $row->verified && $this->isFresh($row, self::VERIFIED_TTL_MINUTES)) {
            return $row->mobile;
        }

        return null;
    }

    public function hasVerifiedMobile(string $mobile): bool
    {
        $row = MobileOtp::query()->where('mobile', $mobile)->first();

        return $row && $row->verified && $this->isFresh($row, self::VERIFIED_TTL_MINUTES);
    }

    /**
     * Single-use: true only if the mobile was proven recently, and burns the proof.
     */
    public function consumeVerifiedMobile(string $mobile): bool
    {
        $row = MobileOtp::query()->where('mobile', $mobile)->first();

        if ($row && $row->verified && $this->isFresh($row, self::VERIFIED_TTL_MINUTES)) {
            $row->delete();

            return true;
        }

        return false;
    }

    /**
     * Prove the mobile for the current request.
     *
     * When the Firebase phone-auth gateway is active the client sends a Firebase ID token
     * (firebase_id_token) that we verify with Google; otherwise an OTP previously confirmed
     * through /validate-otp must exist for the number.
     */
    public function verifyMobileForRequest(Request $request, string $mobile, bool $consume = true): bool
    {
        $firebaseToken = (string) $request->input('firebase_id_token', '');
        if ($firebaseToken !== '') {
            return $this->verifyFirebasePhoneToken($firebaseToken, $mobile, (string) $request->input('country_code', ''));
        }

        return $consume ? $this->consumeVerifiedMobile($mobile) : $this->hasVerifiedMobile($mobile);
    }

    /**
     * Verify a Firebase phone-auth ID token server-side and check it belongs to $mobile.
     */
    public function verifyFirebasePhoneToken(string $idToken, string $mobile, string $dialCode = ''): bool
    {
        try {
            $token = app(\Kreait\Firebase\Contract\Auth::class)->verifyIdToken($idToken);
            $claims = $token->claims();

            $phone = (string) $claims->get('phone_number', '');
            $provider = (string) (($claims->get('firebase') ?? [])['sign_in_provider'] ?? '');
        } catch (\Throwable $e) {
            Log::warning('firebase_phone_token_rejected', ['error' => $e->getMessage()]);

            return false;
        }

        if ($provider !== 'phone' || $phone === '') {
            return false;
        }

        // A Firebase ID token proves the number once: reject replays within its lifetime.
        if (!Cache::add('firebase_phone_token:' . sha1($idToken), 1, now()->addMinutes(65))) {
            return false;
        }

        $claimDigits = preg_replace('/\D+/', '', $phone);
        $mobileDigits = preg_replace('/\D+/', '', $mobile);
        $dialDigits = preg_replace('/\D+/', '', $dialCode);

        if ($mobileDigits === '') {
            return false;
        }

        if ($dialDigits !== '') {
            return hash_equals($claimDigits, $dialDigits . ltrim($mobileDigits, '0'));
        }

        // No dial code supplied: the token's number must end with the full national number.
        return strlen($claimDigits) > strlen($mobileDigits) - 1
            && str_ends_with($claimDigits, ltrim($mobileDigits, '0'));
    }

    /**
     * Record a mobile as verified after a trusted proof (e.g. a verified Firebase token).
     */
    public function markMobileVerified(string $mobile): void
    {
        $row = MobileOtp::query()->firstOrNew(['mobile' => $mobile]);
        $row->otp = (string) random_int(100000, 999999);
        $row->verified = true;
        $row->save();
        $row->touch();
    }

    /* ----------------------------------------------------------------- email */

    public function issueEmail(string $email): string
    {
        $otp = $this->generateCode();

        $row = MailOtp::query()->firstOrNew(['email' => $email]);
        $row->otp = $otp;
        $row->verified = false;
        $row->save();
        $row->touch();

        Cache::forget($this->attemptKey('email', $email));

        return $otp;
    }

    public function confirmEmail(string $email, string $otp): bool
    {
        $row = MailOtp::query()->where('email', $email)->first();

        return $this->confirmRow($row, 'email', $email, $otp);
    }

    public function consumeVerifiedEmail(string $email): bool
    {
        $row = MailOtp::query()->where('email', $email)->first();

        if ($row && $row->verified && $this->isFresh($row, self::VERIFIED_TTL_MINUTES)) {
            $row->delete();

            return true;
        }

        return false;
    }

    /* --------------------------------------------------------------- helpers */

    private function confirmRow($row, string $kind, string $identifier, string $otp): bool
    {
        if (!$row || $otp === '') {
            return false;
        }

        $attemptKey = $this->attemptKey($kind, $identifier);
        $attempts = (int) Cache::get($attemptKey, 0);

        if ($attempts >= self::MAX_ATTEMPTS) {
            $row->delete();
            Cache::forget($attemptKey);

            return false;
        }

        if (!$this->isFresh($row, $row->verified ? self::VERIFIED_TTL_MINUTES : self::OTP_TTL_MINUTES)
            || !hash_equals((string) $row->otp, $otp)) {
            Cache::put($attemptKey, $attempts + 1, now()->addMinutes(self::OTP_TTL_MINUTES));

            return false;
        }

        if (!$row->verified) {
            $row->verified = true;
            $row->save();
            $row->touch();
        }

        Cache::forget($attemptKey);

        return true;
    }

    private function isFresh($row, int $minutes): bool
    {
        $stamp = $row->updated_at ?? $row->created_at;

        return $stamp && Carbon::parse($stamp)->addMinutes($minutes)->isFuture();
    }

    private function attemptKey(string $kind, string $identifier): string
    {
        return 'otp_attempts:' . $kind . ':' . sha1($identifier);
    }
}
