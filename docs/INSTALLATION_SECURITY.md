# Installer, routing and Firebase key: security notes

## The installer ships all of its logic

Nothing is downloaded or executed during installation.

- `app/Providers/RouteServiceProvider.php` contains the complete routing logic and is **never rewritten** at runtime.
  Until the installation is recorded only the installer routes (`routes/Install/install.php`) are served;
  afterwards the API and web routes are served and the installer routes no longer exist.
- The installer sends the purchase code to the licence server (`config/license.php`, visible and overridable) and
  reads back `{"success": bool, "message": string}`. **Only those two fields are used, as data.** The reply is never
  written to disk, included or evaluated. Requests are HTTPS-only.
- "Installed" is a purely local fact: the file `storage/installed`, or `APP_INSTALLED=true` in `.env`.
- `LICENSE_VERIFY=false` skips the licence call completely (only the purchase-code format is checked).

### Updating an existing site

Run the migrations as usual:

```bash
php artisan migrate
```

A site that already has users is recorded as installed automatically, so an update never puts it back into installer
mode. (If you cannot run migrations: `php artisan install:mark-installed`, or set `APP_INSTALLED=true`.)

### Building the package for sale

`storage/installed` and `storage/app/firebase/` are git-ignored. **Do not include them in the ZIP**: a package that
contains `storage/installed` would skip the installer for every buyer.

## Firebase Admin (service account) key

The key is a secret that grants admin access to your Firebase project. It must not be in `public/`.

| Where | How |
|---|---|
| Settings > Firebase > upload | Stored in `storage/app/firebase/firebase.json` (mode 0600). `storage/` is not web accessible. The file is validated (must be a `service_account` key) before it is saved. |
| `.env` | `FIREBASE_CREDENTIALS=/path/outside/the/project/firebase.json` (or `GOOGLE_APPLICATION_CREDENTIALS`). Takes priority over the upload. |

Older versions saved the key to `public/push-configurations/firebase.json`, where anyone could download it at
`https://your-domain/push-configurations/firebase.json`. On update the key is **moved automatically** to private
storage and the public copy is deleted (`php artisan migrate`, or the first request after the update).

**If your site ever ran an older version, treat the key as exposed and rotate it:** Firebase console > Project settings >
Service accounts > Generate new private key, upload it in Settings > Firebase, then delete the old key in Google Cloud
(IAM > Service accounts > Keys).

Confirm it is no longer reachable (should be 404 or 403):

```bash
curl -I https://your-domain/push-configurations/firebase.json
```

Defence in depth for the web server:

- Apache: `public/push-configurations/.htaccess` (shipped) already denies the file.
- nginx: add `location = /push-configurations/firebase.json { return 404; }` to the server block.

## Coordinates in API requests

Every latitude / longitude accepted by the API is validated as a plain decimal in range (`App\Rules\Coordinate`),
and distance queries use bound parameters (`App\Support\Geo\Haversine`); coordinates are never concatenated into SQL.
