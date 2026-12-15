# Food Delivery Module — Deployment Guide

Complete instructions for deploying the Food Delivery addon into an existing taxi platform.

**Version:** 0.1.0  
**Requirements:** Laravel 12+, PHP 8.2+, Inertia + Vue 3 admin

---

## Table of contents

1. [Overview](#1-overview)
2. [Prerequisites](#2-prerequisites)
3. [Files to upload](#3-files-to-upload)
4. [Post-upload commands](#4-post-upload-commands)
5. [Artisan commands reference](#5-artisan-commands-reference)
6. [Post-install verification](#6-post-install-verification)
7. [Updating an existing deployment](#7-updating-an-existing-deployment)
8. [Disable without uninstall](#8-disable-without-uninstall)
9. [Uninstall procedure](#9-uninstall-procedure)
10. [Troubleshooting](#10-troubleshooting)

---

## 1. Overview

The Food Delivery addon is a **self-contained module** that lives in `modules/FoodDelivery/`. Unlike dispatcher/franchise/agent addons (which extract ZIP files into scattered core folders), this module ships as a single folder and integrates through a small set of core hooks.

### What you get after install

| Surface | URL | Requires |
|---------|-----|----------|
| Admin panel | `/food-delivery/admin/dashboard` | Base addon |
| Restaurant store portal | `/food-delivery/store/login` | Base addon |
| Customer website | `/food-delivery` | User-web sub-addon |
| API health check | `GET /api/v1/food/status` | Base addon |

### Deployment flow

```mermaid
flowchart TD
  upload[Upload files to server] --> hooks[Apply core integration hooks]
  hooks --> autoload[composer dump-autoload]
  autoload --> install[php artisan food-delivery:install]
  install --> optionalUserWeb[Optional: install-user-web]
  optionalUserWeb --> optionalDemo[Optional: seed-catalog]
  optionalDemo --> build[npm run build]
  build --> cache[php artisan optimize:clear]
  cache --> verify[Verify URLs and settings]
```

---

## 2. Prerequisites

Before deploying Food Delivery, ensure the **base taxi application** is already running:

- PHP **8.2+** and Laravel **12+**
- `.env` configured (`APP_URL`, `DB_*`, etc.)
- Core database migrated: `php artisan migrate`
- Frontend built at least once: `npm install && npm run build`
- **Storage link** created: `php artisan storage:link`
- **Cron** running Laravel scheduler every minute (required for order auto-cancel):

  ```bash
  * * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
  ```

### Optional but recommended

- **Firebase** configured in admin settings — used for customer OTP login and realtime order updates in the store portal (via existing `get_firebase_settings()` helpers; no module-specific `.env` keys)
- **Queue worker** if your platform uses queued jobs: `php artisan queue:work`

---

## 3. Files to upload

### 3a. Module folder (always required)

Upload the entire folder to your project root:

```
modules/FoodDelivery/
```

This folder contains:

- PHP backend (controllers, models, services, middleware)
- Database migrations and seeders
- Route definitions
- Vue/Inertia pages and components
- Artisan install/uninstall commands

### 3b. Core integration hooks (first-time install only)

If the target application **does not already have Food Delivery integrated**, you must also apply the changes below. These hooks connect the module to the core taxi app. They are documented in `install-manifest.json`.

| File | Change |
|------|--------|
| `composer.json` | Add PSR-4 autoload mapping (see below) |
| `bootstrap/providers.php` | Register the module service provider |
| `resources/js/app.js` | Import CSRF helper from the module |
| `resources/js/Pages/food-delivery/admin/` | **26 thin Inertia wrapper files** (see list below) |
| `resources/js/Components/ModuleSwitcher.vue` | Admin module switcher (Taxi vs Food) |
| `resources/js/Components/nav-bar.vue` | Include `<ModuleSwitcher />` in the navbar |
| `resources/js/Layouts/vertical.vue` | Conditional `FoodDeliveryMenu` sidebar |
| `app/Http/Middleware/HandleInertiaRequests.php` | Share `adminModules`, addon flags |
| `app/Support/FoodDeliveryAuthRedirect.php` | Auth redirect helper for food routes |
| `app/Http/Middleware/Authenticate.php` | Guest redirect for food routes |
| `app/Http/Middleware/RedirectIfAuthenticated.php` | Food route auth handling |
| `app/Exceptions/Handler.php` | Guest redirect via `FoodDeliveryAuthRedirect` |
| `routes/console.php` | Schedule order auto-cancel commands |

#### composer.json

Add inside the `autoload.psr-4` block:

```json
"Modules\\FoodDelivery\\": "modules/FoodDelivery/"
```

#### bootstrap/providers.php

Add to the providers array:

```php
Modules\FoodDelivery\FoodDeliveryServiceProvider::class,
```

#### resources/js/app.js

Add the import (used for CSRF token handling on food customer/store pages):

```javascript
import { refreshCsrfToken, setCsrfToken } from '../../modules/FoodDelivery/resources/js/lib/webHttp.js';
```

#### Admin Inertia wrappers (must be uploaded manually)

The install command **does not** create admin page wrappers. You must upload all files under:

```
resources/js/Pages/food-delivery/admin/
```

Each file is a thin wrapper that re-exports the real Vue page from the module:

```vue
<script>
import Page from '../../../../../modules/FoodDelivery/resources/js/Pages/admin/dashboard.vue';

export default Page;
</script>
```

**Required admin wrapper files (26):**

```
resources/js/Pages/food-delivery/admin/dashboard.vue
resources/js/Pages/food-delivery/admin/settings.vue
resources/js/Pages/food-delivery/admin/cuisines/index.vue
resources/js/Pages/food-delivery/admin/cuisines/create.vue
resources/js/Pages/food-delivery/admin/store-owner-needed-documents/index.vue
resources/js/Pages/food-delivery/admin/store-owner-needed-documents/create.vue
resources/js/Pages/food-delivery/admin/store-needed-documents/index.vue
resources/js/Pages/food-delivery/admin/store-needed-documents/create.vue
resources/js/Pages/food-delivery/admin/store-owners/index.vue
resources/js/Pages/food-delivery/admin/store-owners/create.vue
resources/js/Pages/food-delivery/admin/store-owners/show.vue
resources/js/Pages/food-delivery/admin/store-owners/documents.vue
resources/js/Pages/food-delivery/admin/store-owners/document-upload.vue
resources/js/Pages/food-delivery/admin/pending-store-owners/index.vue
resources/js/Pages/food-delivery/admin/approved-store-owners/index.vue
resources/js/Pages/food-delivery/admin/stores/index.vue
resources/js/Pages/food-delivery/admin/stores/create.vue
resources/js/Pages/food-delivery/admin/stores/documents.vue
resources/js/Pages/food-delivery/admin/stores/document-upload.vue
resources/js/Pages/food-delivery/admin/pending-stores/index.vue
resources/js/Pages/food-delivery/admin/approved-stores/index.vue
resources/js/Pages/food-delivery/admin/stores/menu/index.vue
resources/js/Pages/food-delivery/admin/stores/menu/category-form.vue
resources/js/Pages/food-delivery/admin/stores/menu/item-form.vue
resources/js/Pages/food-delivery/admin/stores/menu/item-customize.vue
resources/js/Pages/food-delivery/admin/refund-requests/index.vue
```

#### Store portal and user-web wrappers (auto-created)

These are **created automatically** by install commands — you do not need to upload them manually:

- `resources/js/Pages/food-delivery/store/` — created by `food-delivery:install` (via `food-delivery:install-store-portal`)
- `resources/js/Pages/food-delivery/user-web/` — created by `food-delivery:install-user-web`

#### routes/console.php

Add these scheduled commands (if not already present):

```php
Schedule::command('food-delivery:cancel-unpaid-orders')
    ->everyMinute();

Schedule::command('food-delivery:cancel-unaccepted-orders')
    ->everyMinute();
```

---

## 4. Post-upload commands

Run these commands **on the server** in order after uploading files. Replace `/path-to-your-project` with your actual project root.

### Step 1 — Register autoloading

```bash
cd /path-to-your-project
composer dump-autoload
```

### Step 2 — Install the base addon

```bash
php artisan food-delivery:install --force
```

This command:

1. Runs 17 module migrations from `modules/FoodDelivery/Database/migrations`
2. Seeds Food Delivery settings (`food-delivery-addon = 1`)
3. Seeds roles, permissions, and default required documents
4. Creates store portal Inertia wrappers (`food-delivery:install-store-portal`)
5. Removes stale `public/hot` if present (leftover from Vite dev server)

Expected output includes:

```
Food Delivery addon installed successfully.
Admin dashboard: /food-delivery/admin/dashboard
Restaurant portal: /food-delivery/store/login
API status: GET /api/v1/food/status
Run: npm run build  (then hard-refresh the browser)
```

### Step 3 — Optional: Enable customer website

Skip this if you only need admin + store portal.

```bash
php artisan food-delivery:install-user-web --force
```

This command:

1. Enables `food-delivery-user-web-addon` setting
2. Seeds demo banners and store offers
3. Creates user-web Inertia wrappers

Customer site URL: `/food-delivery`

### Step 4 — Optional: Seed demo catalog

For testing with sample restaurants, menus, and orders:

```bash
php artisan food-delivery:seed-catalog
```

To place demo restaurants near your test location:

```bash
FOOD_DEMO_BASE_LAT=12.9716 FOOD_DEMO_BASE_LNG=77.5946 FOOD_DEMO_BASE_CITY=Bengaluru php artisan food-delivery:seed-catalog
```

Or add to `.env`:

```env
FOOD_DEMO_BASE_LAT=12.9716
FOOD_DEMO_BASE_LNG=77.5946
FOOD_DEMO_BASE_CITY=Bengaluru
FOOD_DEMO_BASE_ADDRESS=MG Road
FOOD_DEMO_DELIVERY_RADIUS_KM=15
FOOD_DEMO_IMAGES_PATH=/path/to/custom/demo/images
```

Demo images can be placed under:

```
modules/FoodDelivery/Database/Seeders/data/food-demo-images/
```

See `Database/Seeders/data/food-demo-images/README.md` for folder structure.

**Demo store owner login:** `food-catalog-demo-owner@local.test` / `password`

Additional seed options:

```bash
# Re-seed from scratch (removes previous FDEMO-* restaurants)
php artisan food-delivery:seed-catalog --fresh

# Move existing demo stores to new coordinates
php artisan food-delivery:relocate-demo-catalog --lat=12.9716 --lng=77.5946 --city=Bengaluru
```

### Step 5 — Build frontend assets

**Required** after every install or frontend update.

```bash
npm install        # only if node_modules missing or package.json changed
npm run build
```

Then hard-refresh the browser (Ctrl+Shift+R / Cmd+Shift+R).

### Step 6 — Clear caches (production)

```bash
php artisan optimize:clear
```

Or individually:

```bash
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan cache:clear
```

### Step 7 — Ensure storage link exists

```bash
php artisan storage:link
```

The module stores uploads under:

```
storage/app/uploads/food/
├── cuisines/
├── menu-items/
├── documents/
│   ├── store-owners/
│   └── stores/
└── banners/
```

Ensure the web server user can write to `storage/` and `bootstrap/cache/`.

### Step 8 — Verify scheduler (production)

Confirm cron is configured:

```bash
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
```

Verify food commands appear in the schedule:

```bash
php artisan schedule:list
```

You should see:

- `food-delivery:cancel-unpaid-orders` — every minute
- `food-delivery:cancel-unaccepted-orders` — every minute

### Quick reference — full first-time install

```bash
cd /path-to-your-project
composer dump-autoload
php artisan food-delivery:install --force
php artisan food-delivery:install-user-web --force    # optional
php artisan food-delivery:seed-catalog                # optional
npm run build
php artisan optimize:clear
php artisan storage:link
```

---

## 5. Artisan commands reference

| Command | Description |
|---------|-------------|
| `food-delivery:install` | First-time base install: migrate, seed settings/roles/docs, create store portal wrappers |
| `food-delivery:install-user-web` | Enable customer website sub-addon and create user-web wrappers |
| `food-delivery:install-store-portal` | Re-create missing store portal Inertia wrappers |
| `food-delivery:seed-catalog` | Seed demo cuisines, restaurants, menus, and orders |
| `food-delivery:relocate-demo-catalog` | Move existing `FDEMO-*` demo stores to new coordinates |
| `food-delivery:cancel-unpaid-orders` | Cancel unpaid orders past timeout (also scheduled) |
| `food-delivery:cancel-unaccepted-orders` | Cancel unaccepted orders past timeout (also scheduled) |
| `food-delivery:uninstall` | Roll back migrations, remove settings, delete Inertia wrappers |

All install commands accept `--force` to skip confirmation prompts (useful on servers).

---

## 6. Post-install verification

Run through this checklist after deployment:

- [ ] `GET /api/v1/food/status` returns a success response
- [ ] Admin dashboard loads: `/food-delivery/admin/dashboard`
- [ ] Food Delivery sidebar appears when on food admin pages
- [ ] Module switcher in admin navbar shows "Food Delivery" option
- [ ] Store portal login loads: `/food-delivery/store/login`
- [ ] Customer site loads (if enabled): `/food-delivery`
- [ ] Admin **Settings → Food Delivery Settings** shows `food-delivery-addon = yes`
- [ ] Browser hard-refreshed after `npm run build`
- [ ] `php artisan schedule:list` shows food cancel commands

### Flutter store app (base)

A merchant Flutter client lives at `restart_store_new` (sibling of the user/driver apps).

- Base shell docs: `restart_store_new/STORE_APP_BASE.md`
- Current mobile JSON (`/api/v1/store`) covers orders, POS, and device token only
- **Gap:** add Sanctum `POST /api/v1/store/login` before replacing the app’s local demo session

### Test API health

```bash
curl -s https://your-domain.com/api/v1/food/status
```

---

## 7. Updating an existing deployment

When uploading a **new version** of `modules/FoodDelivery/` to a server that already has the addon installed:

```bash
cd /path-to-your-project
composer dump-autoload
php artisan migrate --path=modules/FoodDelivery/Database/migrations --force
npm run build
php artisan optimize:clear
```

Do **not** re-run `food-delivery:install` unless you are doing a fresh install — it re-seeds settings and may overwrite configuration.

If new admin pages were added in the update, upload any new wrapper files under `resources/js/Pages/food-delivery/admin/`.

To re-create missing store portal wrappers:

```bash
php artisan food-delivery:install-store-portal --force
npm run build
```

---

## 8. Disable without uninstall

To temporarily disable Food Delivery without removing data:

1. Go to **Admin → Settings → Food Delivery Settings**
2. Set `food-delivery-addon` to **No** (value `0`)

Or update the database directly:

```sql
UPDATE settings SET value = '0' WHERE name = 'food-delivery-addon';
```

Then clear settings cache:

```bash
php artisan cache:clear
```

When disabled:

- All food routes are blocked by middleware
- Food Delivery menu and module switcher entry are hidden
- Data remains in the database

Re-enable by setting the value back to `1`.

---

## 9. Uninstall procedure

### Step 1 — Run uninstall command

```bash
php artisan food-delivery:uninstall --force
```

This:

- Rolls back all module migrations
- Deletes Food Delivery settings from the database
- Removes all Inertia wrappers under `resources/js/Pages/food-delivery/`
- Deletes uploaded cuisine images from storage

### Step 2 — Remove module files

```bash
rm -rf modules/FoodDelivery/
```

### Step 3 — Remove core integration hooks

Manually revert (if fully removing the addon):

1. Remove provider line from `bootstrap/providers.php`
2. Remove PSR-4 entry from `composer.json`
3. Remove or revert changes in core hook files listed in [Section 3b](#3b-core-integration-hooks-first-time-install-only)

### Step 4 — Rebuild

```bash
composer dump-autoload
npm run build
php artisan optimize:clear
```

---

## 10. Troubleshooting

| Problem | Cause | Fix |
|---------|-------|-----|
| Blank or 404 admin food pages | Admin Inertia wrappers missing | Upload all 26 files under `resources/js/Pages/food-delivery/admin/` |
| "Unable to locate file in Vite manifest" | Frontend not built or stale dev manifest | Delete `public/hot`, run `npm run build`, hard-refresh browser |
| `Class Modules\FoodDelivery\Database\Seeders\... not found` | Folder names on Linux are case-sensitive; PSR-4 requires `Database/Seeders/` and `Config/` (not lowercase `database/seeders` or `config`) | Re-upload module with correct folder casing, then run `composer dump-autoload` |
| Customer site returns 403 or "disabled" | User-web sub-addon not enabled | Run `php artisan food-delivery:install-user-web --force` or enable `food-delivery-user-web-addon` in settings |
| Store portal pages missing | Store wrappers not created | Run `php artisan food-delivery:install-store-portal --force` then `npm run build` |
| Orders not auto-cancelling | Scheduler not running | Verify cron entry and `php artisan schedule:list` |
| Uploaded images not showing | Storage link missing or permissions | Run `php artisan storage:link`, check `storage/app/uploads/food/` is writable |
| OTP / customer login not working | Firebase not configured | Configure Firebase in admin settings; ensure `enable_firebase_otp` SMS mode if using OTP |
| Module switcher not visible | Missing core hooks or addon disabled | Verify `HandleInertiaRequests.php` shares `adminModules`; check `food-delivery-addon = 1` |
| CSRF token errors on food pages | Missing `webHttp.js` import | Verify `resources/js/app.js` imports from module `webHttp.js` |
| Demo restaurants not visible | Wrong location or user-web disabled | Re-seed with correct lat/lng; enable user-web addon |

### Useful debug commands

```bash
# Check if module commands are registered
php artisan list food-delivery

# Check migration status for module
php artisan migrate:status --path=modules/FoodDelivery/Database/migrations

# Run scheduler once manually
php artisan schedule:run

# Run a single food cancel command
php artisan food-delivery:cancel-unpaid-orders
php artisan food-delivery:cancel-unaccepted-orders
```

---

## Related files

| File | Purpose |
|------|---------|
| `README.md` | Quick install/uninstall summary |
| `install-manifest.json` | Machine-readable list of core hooks |
| `config/food-delivery.php` | Module config and demo catalog env keys |
| `config/Settings.php` | All admin-managed setting definitions |
| `docs/FOOD_DELIVERY_MODULE_PLAN.md` | Architecture and design reference (in project root) |
| `docs/SCHEDULER_AND_CRON.md` | Cron setup for the base application |
