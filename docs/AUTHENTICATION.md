# Authentication, OTP and Firebase setup

All identity checks are enforced **on the server**. A mobile number, e-mail, social id or "OTP verified" flag sent by an app or browser is never trusted on its own.

## How verification works

1. The client asks for an OTP (`POST /api/v1/mobile-otp`, or Firebase phone auth in the app).
2. The client proves it: `POST /api/v1/validate-otp` (SMS), or `POST /api/v1/verify-firebase-otp` (Firebase).
3. The server records the mobile as **verified** (valid 15 minutes).
4. The next sensitive call (login, register, social sign-up, password reset/update) **consumes** that proof. It works once.

| Rule | Value |
|---|---|
| Issued OTP valid for | 10 minutes |
| Wrong guesses per OTP | 5, then the OTP is invalidated |
| Verified proof valid for | 15 minutes, single use |
| OTP in API responses | Never returned |
| Rate limits | OTP send 5/min, OTP/token verify 10/min, register and password endpoints 5/min (per IP) |

Expired OTP rows are removed by the `clear:otp` scheduled command, so the cron entry in [SCHEDULER_AND_CRON.md](SCHEDULER_AND_CRON.md) is required.

## Environment variables

| Variable | Required | Purpose |
|---|---|---|
| `GOOGLE_CLIENT_ID` | For Google login | Web OAuth client ID. Tokens issued to any other client are rejected. |
| `GOOGLE_ALLOWED_CLIENT_IDS` | For Google login in the mobile apps | Comma-separated **Android and iOS** OAuth client IDs, e.g. `123-abc.apps.googleusercontent.com,123-def.apps.googleusercontent.com`. If empty, only `GOOGLE_CLIENT_ID` is accepted. |
| `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` | For Facebook login | The server checks every Facebook token belongs to this app. If either is empty, Facebook login is rejected. |
| `APPLE_CLIENT_ID`, `APPLE_TEAM_ID`, `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY` | For Apple login | The Apple token audience must match the client ID (or an app bundle ID). |
| `FIREBASE_CREDENTIALS` (or `GOOGLE_APPLICATION_CREDENTIALS`) | For Firebase OTP | Path to the service-account JSON of the **same Firebase project the apps use**. |
| `APP_FOR` | No | Must not be `demo` on a live site. `demo` makes OTPs the fixed value `123456` (the OTP service only honours it when `APP_ENV` is not `production`, but do not rely on that alone). |

Social login fails closed: a missing or wrong client ID means the login is rejected, not accepted without a check.

## Firebase phone OTP requirements

Only needed if you enable **Firebase OTP** in the SMS settings.

1. **Server:** set `FIREBASE_CREDENTIALS` to the service-account JSON of the Firebase project that the apps and the web page use. A different project makes every verification fail.
2. **Firebase console:** enable *Authentication → Sign-in method → Phone*.
3. **Apps (user and driver):** use the build that includes the Firebase ID-token step. After Firebase confirms the SMS code, the app calls `POST /api/v1/verify-firebase-otp` with `mobile`, `firebase_id_token` and `country_code`. Older builds do not send it, and login/register in Firebase mode is rejected until users update.
4. **Web booking page:** rebuild the front-end (`npm run build`). The page sends the Firebase ID token to `POST /social/mobile-otp-verified`.
5. Each Firebase token can be used once; the server rejects a replayed token.

SMS-gateway OTP mode (Twilio, MSG91, etc.) needs no client change.

## Endpoints

| Endpoint | Auth requirement |
|---|---|
| `POST /api/v1/mobile-otp` | Sends an OTP. |
| `POST /api/v1/validate-otp` | Confirms the SMS OTP. Returns `{success, message}` only. |
| `POST /api/v1/verify-firebase-otp` | Body: `mobile`, `firebase_id_token`, `country_code`. Server verifies the token and that its phone number matches. |
| `POST /api/v1/user/login`, `driver/login` | Password, or a confirmed OTP/Firebase proof for the mobile. Mobile alone, `social_id` and `social_unique_id` are rejected. |
| `POST /api/v1/user/social/{provider}` | Provider token verified against this app. A new account or a link by mobile needs a verified mobile. A provider e-mail links to an existing account only if the provider marks it verified. |
| `POST /api/v1/user/register`, `driver/register`, `owner/register`, web `POST /user/register` | Verified mobile required. Registering never logs in an existing account. |
| `POST /api/v1/user/update-password`, `driver/update-password`, `POST /api/v1/password/reset` (mobile) | Verified mobile or e-mail required. Only user, driver and owner roles. All the account's tokens are revoked afterwards. |
| `POST /api/v1/password/forgot`, `password/reset` (e-mail + token) | Emailed reset token. |

There is **no public admin registration**. Staff and admin accounts are created only from the authenticated admin panel by a user with the permission.

## Known limits

- The logged-in web `/update-password` form does not ask for the current password.
- The web social callback logs, but does not reject, an OAuth `state` mismatch.
