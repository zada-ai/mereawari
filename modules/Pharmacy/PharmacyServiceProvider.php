<?php

namespace Modules\Pharmacy;

use App\Models\Request\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Modules\Pharmacy\Console\CancelExhaustedNoDriverPharmacyOrdersCommand;
use Modules\Pharmacy\Console\CancelUnacceptedPharmacyOrdersCommand;
use Modules\Pharmacy\Console\InstallPharmacyCommand;
use Modules\Pharmacy\Console\ProcessPharmacyStorePayoutsCommand;
use Modules\Pharmacy\Console\SeedPharmacyCatalogCommand;
use Modules\Pharmacy\Console\UninstallPharmacyCommand;
use Modules\Pharmacy\Http\Middleware\EnsurePharmacyAdminAccess;
use Modules\Pharmacy\Http\Middleware\PharmacyAddonChecking;
use Modules\Pharmacy\Http\Middleware\PharmacyStorePortalChecking;
use Modules\Pharmacy\Http\Middleware\PharmacyUserWebAddonChecking;
use Modules\Pharmacy\Observers\RequestPharmacyOrderSyncObserver;

class PharmacyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/Config/pharmacy.php', 'pharmacy');
    }

    public function boot(): void
    {
        \App\Support\BulkImport\BulkImportRegistry::register('pharmacy', fn (int $storeId) => new \Modules\Pharmacy\Services\PharmacyProductImportAdapter(\Modules\Pharmacy\Models\PharmacyStore::findOrFail($storeId)));

        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'pharmacy-delivery');

        if (file_exists(__DIR__.'/routes/web.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/web.php');
        }

        if (file_exists(__DIR__.'/routes/api.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        }

        if (file_exists(__DIR__.'/routes/store-portal.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/store-portal.php');
        }

        if (file_exists(__DIR__.'/routes/store-api.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/store-api.php');
        }

        if (file_exists(__DIR__.'/routes/user-web.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/user-web.php');
        }

        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('pharmacy_addon', PharmacyAddonChecking::class);
        $router->aliasMiddleware('pharmacy_user_web_addon', PharmacyUserWebAddonChecking::class);
        $router->aliasMiddleware('pharmacy_store_portal', PharmacyStorePortalChecking::class);
        $router->aliasMiddleware('pharmacy_admin', EnsurePharmacyAdminAccess::class);

        Request::observe(RequestPharmacyOrderSyncObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallPharmacyCommand::class,
                SeedPharmacyCatalogCommand::class,
                UninstallPharmacyCommand::class,
                CancelUnacceptedPharmacyOrdersCommand::class,
                CancelExhaustedNoDriverPharmacyOrdersCommand::class,
                ProcessPharmacyStorePayoutsCommand::class,
            ]);
        }
    }
}
