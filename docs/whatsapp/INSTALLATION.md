# WhatsApp Booking Agent — Installation

## Prerequisites

- PHP 8.2+, Laravel 12 Rebytes app
- Queue worker (`database` or `redis`)
- Meta WhatsApp Cloud API app (Business Account ID, Phone Number ID, permanent token, App Secret)

## Steps

1. **Composer autoload** (already mapped in `composer.json`):
   ```bash
   composer dump-autoload
   ```

2. **Migrate** (module migrations load via `WhatsAppServiceProvider`):
   ```bash
   php artisan migrate
   ```

3. **Install settings, permissions, stub flows**:
   ```bash
   php artisan whatsapp:install
   ```

4. **Queue worker** (required for outbound replies):
   ```bash
   php artisan queue:work
   ```

5. **Admin configuration**
   - Open **WhatsApp → Configuration**
   - Enable addon + mark account active
   - Paste Business Account ID, Phone Number ID, Access Token, App Secret, Verify Token
   - Secrets are stored **encrypted in DB** — never written to `.env`

6. **Meta webhook**
   - Callback URL: `{APP_URL}/api/v1/whatsapp/webhook` (shown on the config page)
   - Verify token: same value saved in Configuration
   - Subscribe to `messages` field

## CSRF

Webhook lives under `/api/v1/...`. `VerifyCsrfToken` already excepts `api/*`.

## Re-seed flows

```bash
php artisan whatsapp:seed-flows
```

## Disable

Turn off **Enable WhatsApp Addon** on the configuration page (or set `settings.whatsapp-addon` to `0`). Processing and outbound sends stop; configuration page remains reachable.
