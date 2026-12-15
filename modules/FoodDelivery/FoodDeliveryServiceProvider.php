<?php

namespace Modules\FoodDelivery;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use App\Models\Request\Request;
use Modules\FoodDelivery\Observers\RequestFoodOrderSyncObserver;
use Modules\FoodDelivery\Console\BackfillStoreEarningsCommand;
use Modules\FoodDelivery\Console\CancelExhaustedNoDriverOrdersCommand;
use Modules\FoodDelivery\Console\CancelUnacceptedFoodOrdersCommand;
use Modules\FoodDelivery\Console\CancelUnpaidFoodOrdersCommand;
use Modules\FoodDelivery\Console\InstallFoodDeliveryCommand;
use Modules\FoodDelivery\Console\InstallFoodDeliveryStorePortalCommand;
use Modules\FoodDelivery\Console\InstallFoodDeliveryUserWebCommand;
use Modules\FoodDelivery\Console\ProcessStorePayoutsCommand;
use Modules\FoodDelivery\Console\RemindCodSettlementsCommand;
use Modules\FoodDelivery\Console\RelocateFoodDeliveryCatalogCommand;
use Modules\FoodDelivery\Console\SeedFoodDeliveryCatalogCommand;
use Modules\FoodDelivery\Console\UninstallFoodDeliveryCommand;
use Modules\FoodDelivery\Http\Middleware\FoodDeliveryAddonChecking;
use Modules\FoodDelivery\Http\Middleware\FoodDeliveryStoreOwnerChecking;
use Modules\FoodDelivery\Http\Middleware\FoodDeliveryStorePortalChecking;
use Modules\FoodDelivery\Http\Middleware\FoodDeliveryUserWebAddonChecking;

class FoodDeliveryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/Config/food-delivery.php', 'food-delivery');
    }

    public function boot(): void
    {
        \App\Support\BulkImport\BulkImportRegistry::register('food', fn (int $storeId) => new \Modules\FoodDelivery\Services\FoodMenuImportAdapter(\Modules\FoodDelivery\Models\FoodStore::findOrFail($storeId)));

        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'food-delivery');

        if (file_exists(__DIR__.'/routes/web.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/web.php');
        }

        if (file_exists(__DIR__.'/routes/api.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        }

        if (file_exists(__DIR__.'/routes/user-web.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/user-web.php');
        }

        if (file_exists(__DIR__.'/routes/store-portal.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/store-portal.php');
        }

        if (file_exists(__DIR__.'/routes/store-api.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/store-api.php');
        }

        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('food_delivery_addon', FoodDeliveryAddonChecking::class);
        $router->aliasMiddleware('food_delivery_user_web_addon', FoodDeliveryUserWebAddonChecking::class);
        $router->aliasMiddleware('food_delivery_store_owner', FoodDeliveryStoreOwnerChecking::class);
        $router->aliasMiddleware('food_delivery_store_portal', FoodDeliveryStorePortalChecking::class);

        Request::observe(RequestFoodOrderSyncObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallFoodDeliveryCommand::class,
                InstallFoodDeliveryUserWebCommand::class,
                InstallFoodDeliveryStorePortalCommand::class,
                SeedFoodDeliveryCatalogCommand::class,
                RelocateFoodDeliveryCatalogCommand::class,
                UninstallFoodDeliveryCommand::class,
                CancelUnpaidFoodOrdersCommand::class,
                CancelUnacceptedFoodOrdersCommand::class,
                CancelExhaustedNoDriverOrdersCommand::class,
                BackfillStoreEarningsCommand::class,
                ProcessStorePayoutsCommand::class,
                RemindCodSettlementsCommand::class,
            ]);
        }
    }
}
