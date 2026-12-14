<?php

namespace Modules\Grocery;

use App\Models\Request\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Modules\Grocery\Console\CancelExhaustedNoDriverGroceryOrdersCommand;
use Modules\Grocery\Console\CancelUnacceptedGroceryOrdersCommand;
use Modules\Grocery\Console\InstallGroceryCommand;
use Modules\Grocery\Console\ProcessGroceryStorePayoutsCommand;
use Modules\Grocery\Console\SeedGroceryCatalogCommand;
use Modules\Grocery\Console\UninstallGroceryCommand;
use Modules\Grocery\Http\Middleware\EnsureGroceryAdminAccess;
use Modules\Grocery\Http\Middleware\GroceryAddonChecking;
use Modules\Grocery\Http\Middleware\GroceryStorePortalChecking;
use Modules\Grocery\Http\Middleware\GroceryUserWebAddonChecking;
use Modules\Grocery\Observers\RequestGroceryOrderSyncObserver;

class GroceryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/Config/grocery.php', 'grocery');
    }

    public function boot(): void
    {
        \App\Support\BulkImport\BulkImportRegistry::register('grocery', fn (int $storeId) => new \Modules\Grocery\Services\GroceryProductImportAdapter(\Modules\Grocery\Models\GroceryStore::findOrFail($storeId)));

        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'grocery-delivery');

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
        $router->aliasMiddleware('grocery_addon', GroceryAddonChecking::class);
        $router->aliasMiddleware('grocery_user_web_addon', GroceryUserWebAddonChecking::class);
        $router->aliasMiddleware('grocery_store_portal', GroceryStorePortalChecking::class);
        $router->aliasMiddleware('grocery_admin', EnsureGroceryAdminAccess::class);

        Request::observe(RequestGroceryOrderSyncObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallGroceryCommand::class,
                SeedGroceryCatalogCommand::class,
                UninstallGroceryCommand::class,
                CancelUnacceptedGroceryOrdersCommand::class,
                CancelExhaustedNoDriverGroceryOrdersCommand::class,
                ProcessGroceryStorePayoutsCommand::class,
            ]);
        }
    }
}
