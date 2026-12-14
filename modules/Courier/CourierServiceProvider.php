<?php

namespace Modules\Courier;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Modules\Courier\Console\DiagnoseCourierPoolCommand;
use Modules\Courier\Console\CancelUnpaidCourierOrdersCommand;
use Modules\Courier\Console\ExpireCourierPoolCommand;
use Modules\Courier\Console\InstallCourierCommand;
use Modules\Courier\Console\SettleCourierEarningsCommand;
use Modules\Courier\Console\UninstallCourierCommand;
use Modules\Courier\Http\Middleware\CourierAddonChecking;
use Modules\Courier\Http\Middleware\EnsureCourierAdminAccess;

class CourierServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/Config/courier.php', 'courier');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'courier');

        if (file_exists(__DIR__.'/routes/web.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/web.php');
        }

        if (file_exists(__DIR__.'/routes/api.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        }

        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('courier_addon', CourierAddonChecking::class);
        $router->aliasMiddleware('courier_admin', EnsureCourierAdminAccess::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCourierCommand::class,
                UninstallCourierCommand::class,
                DiagnoseCourierPoolCommand::class,
                ExpireCourierPoolCommand::class,
                CancelUnpaidCourierOrdersCommand::class,
                SettleCourierEarningsCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('courier:expire-pool')->everyMinute()->withoutOverlapping();
            $schedule->command('courier:settle-pending')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('courier:cancel-unpaid')->everyMinute()->withoutOverlapping();
        });
    }
}
