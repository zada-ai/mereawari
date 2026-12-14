<?php

namespace Modules\Ecommerce;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Modules\Ecommerce\Console\ExpireUnconfirmedOrdersCommand;
use Modules\Ecommerce\Console\InstallEcommerceCommand;
use Modules\Ecommerce\Console\SyncCourierDeliveriesCommand;
use Modules\Ecommerce\Console\SeedEcommerceCatalogCommand;
use Modules\Ecommerce\Console\UninstallEcommerceCommand;
use Modules\Ecommerce\Http\Middleware\EnsureEcommerceAdminAccess;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCourierService;
use Modules\Ecommerce\Observers\EcommerceVariantStockObserver;
use Modules\Ecommerce\Http\Middleware\EcommerceAddonChecking;
use Modules\Ecommerce\Http\Middleware\EcommerceStorePortalChecking;

class EcommerceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/Config/ecommerce.php', 'ecommerce');
    }

    public function boot(): void
    {
        \App\Support\BulkImport\BulkImportRegistry::register('ecommerce', fn (int $storeId) => app(\Modules\Ecommerce\Services\EcommerceProductImportAdapter::class, ['store' => \Modules\Ecommerce\Models\EcommerceStore::findOrFail($storeId)]));

        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'ecommerce');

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
        $router->aliasMiddleware('ecommerce_addon', EcommerceAddonChecking::class);
        $router->aliasMiddleware('ecommerce_user_web_addon', \Modules\Ecommerce\Http\Middleware\EcommerceUserWebAddonChecking::class);
                $router->aliasMiddleware('ecommerce_store_portal', EcommerceStorePortalChecking::class);
        $router->aliasMiddleware('ecommerce_admin', EnsureEcommerceAdminAccess::class);
        $router->aliasMiddleware('ecommerce_permission', \Modules\Ecommerce\Http\Middleware\EnsureEcommercePermission::class);

        $this->registerRateLimiters();

        EcommerceProductVariant::observe(EcommerceVariantStockObserver::class);
        \Modules\Ecommerce\Models\EcommerceSubOrder::observe(\Modules\Ecommerce\Observers\EcommerceSubOrderEstimateObserver::class);

        // Delivery progress from Courier. Courier is optional, so the event class is only referenced when it exists.
        if (class_exists(\Modules\Courier\Events\CourierSourceChanged::class)) {
            \Illuminate\Support\Facades\Event::listen(\Modules\Courier\Events\CourierSourceChanged::class, function ($event) {
                if ($event->sourceType === \Modules\Ecommerce\Services\EcommerceReturnCourierService::SOURCE) {
                    try {
                        app(\Modules\Ecommerce\Services\EcommerceReturnCourierService::class)->sync((int) $event->sourceId);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Ecommerce return courier sync failed', ['return_id' => $event->sourceId, 'message' => $e->getMessage()]);
                    }

                    return;
                }
                if ($event->sourceType !== EcommerceCourierService::SOURCE) {
                    return;
                }
                try {
                    app(EcommerceCourierService::class)->sync($event->sourceId);
                } catch (\Throwable $e) {
                    // The repair sweep (ecommerce:sync-courier) catches up; a driver's action must never fail over this.
                    \Illuminate\Support\Facades\Log::warning('Ecommerce courier sync failed', ['sub_order_id' => $event->sourceId, 'message' => $e->getMessage()]);
                }
            });
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('ecommerce:expire-unconfirmed')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('ecommerce:sync-courier')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('ecommerce:process-returns')->everyFifteenMinutes()->withoutOverlapping();
            $schedule->command('ecommerce:health')->hourly()->withoutOverlapping();
            $schedule->command('ecommerce:prune')->dailyAt('04:00')->withoutOverlapping();
            $schedule->command('ecommerce:build-payouts')->weeklyOn(1, '03:00')->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                ExpireUnconfirmedOrdersCommand::class,
                SyncCourierDeliveriesCommand::class,
                \Modules\Ecommerce\Console\ProcessReturnsCommand::class,
                \Modules\Ecommerce\Console\BuildPayoutsCommand::class,
                \Modules\Ecommerce\Console\HealthCheckCommand::class,
                \Modules\Ecommerce\Console\PruneEcommerceCommand::class,
                \Modules\Ecommerce\Console\ScenarioCommand::class,
                InstallEcommerceCommand::class,
                SeedEcommerceCatalogCommand::class,
                UninstallEcommerceCommand::class,
            ]);
        }
    }

    /**
     * Per-signed-in-customer (or per-IP when anonymous) request budgets for the marketplace APIs. Generous for ordinary
     * use, tight where a loop or a script would do damage: placing orders, asking for returns, guessing seller logins.
     */
    private function registerRateLimiters(): void
    {
        $by = fn (Request $r) => (string) ($r->user()?->getAuthIdentifier() ?: $r->ip());

        RateLimiter::for('ecommerce-browse', fn (Request $r) => Limit::perMinute(240)->by('browse:'.$by($r)));
        RateLimiter::for('ecommerce-search', fn (Request $r) => Limit::perMinute(90)->by('search:'.$by($r)));
        RateLimiter::for('ecommerce-cart', fn (Request $r) => Limit::perMinute(90)->by('cart:'.$by($r)));
        RateLimiter::for('ecommerce-quote', fn (Request $r) => Limit::perMinute(30)->by('quote:'.$by($r)));
        RateLimiter::for('ecommerce-checkout', fn (Request $r) => Limit::perMinute(10)->by('checkout:'.$by($r)));
        RateLimiter::for('ecommerce-return', fn (Request $r) => [Limit::perMinute(6)->by('return:'.$by($r)), Limit::perDay(40)->by('return-day:'.$by($r))]);
        RateLimiter::for('ecommerce-seller', fn (Request $r) => Limit::perMinute(240)->by('seller:'.$by($r)));
        RateLimiter::for('ecommerce-login', fn (Request $r) => [Limit::perMinute(10)->by('login:'.$r->ip()), Limit::perMinute(5)->by('login-id:'.strtolower((string) $r->input('email')).'|'.$r->ip())]);
    }
}
