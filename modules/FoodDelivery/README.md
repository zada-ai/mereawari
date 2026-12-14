# Food Delivery Addon

Self-contained food delivery module for the taxi platform.

See **[DEPLOYMENT.md](DEPLOYMENT.md)** for complete deployment instructions (file upload, core hooks, post-upload commands, production checklist, and troubleshooting).

## Requirements

- Laravel 12+
- PHP 8.2+
- Existing taxi platform with Inertia + Vue 3 admin

## Install

1. Ensure this folder exists at `modules/FoodDelivery/`
2. Ensure `composer.json` includes:
   ```json
   "Modules\\FoodDelivery\\": "modules/FoodDelivery/"
   ```
3. Ensure `bootstrap/providers.php` registers:
   ```php
   Modules\FoodDelivery\FoodDeliveryServiceProvider::class,
   ```
4. Run:
   ```bash
   composer dump-autoload
   php artisan food-delivery:install
   ```

## Uninstall

```bash
php artisan food-delivery:uninstall
rm -rf modules/FoodDelivery/
```

Remove the provider line from `bootstrap/providers.php` and the PSR-4 entry from `composer.json`, then run `composer dump-autoload`.

## Routes

| Route | Description |
|-------|-------------|
| `GET /food-delivery/admin/dashboard` | Admin placeholder dashboard |
| `GET /api/v1/food/status` | API health check |

## Disable without uninstall

Set `food-delivery-addon` setting to `0` in the database or admin settings (Phase 1).
