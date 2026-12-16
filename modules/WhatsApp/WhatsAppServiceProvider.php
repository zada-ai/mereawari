<?php

namespace Modules\WhatsApp;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\WhatsApp\Console\DiagnoseWhatsAppCommand;
use Modules\WhatsApp\Console\InstallWhatsAppCommand;
use Modules\WhatsApp\Console\SeedWhatsAppFlowsCommand;
use Modules\WhatsApp\Events\WhatsAppMessageReceived;
use Modules\WhatsApp\Events\WhatsAppMessageSent;
use Modules\WhatsApp\Events\WhatsAppSessionEnded;
use Modules\WhatsApp\Events\WhatsAppSessionStarted;
use Modules\WhatsApp\Http\Middleware\VerifyMetaSignature;
use Modules\WhatsApp\Http\Middleware\WhatsAppAddonChecking;
use Modules\WhatsApp\Listeners\LogWhatsAppLifecycle;
use Modules\WhatsApp\Services\Intent\IntentDetectorInterface;
use Modules\WhatsApp\Services\Intent\KeywordIntentDetector;

class WhatsAppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/Config/whatsapp.php', 'whatsapp');
        $this->app->bind(IntentDetectorInterface::class, KeywordIntentDetector::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');

        if (file_exists(__DIR__.'/routes/web.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/web.php');
        }

        if (file_exists(__DIR__.'/routes/api.php')) {
            $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        }

        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('whatsapp_addon', WhatsAppAddonChecking::class);
        $router->aliasMiddleware('whatsapp_meta_signature', VerifyMetaSignature::class);

        Event::listen(WhatsAppMessageReceived::class, [LogWhatsAppLifecycle::class, 'messageReceived']);
        Event::listen(WhatsAppMessageSent::class, [LogWhatsAppLifecycle::class, 'messageSent']);
        Event::listen(WhatsAppSessionStarted::class, [LogWhatsAppLifecycle::class, 'sessionStarted']);
        Event::listen(WhatsAppSessionEnded::class, [LogWhatsAppLifecycle::class, 'sessionEnded']);

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallWhatsAppCommand::class,
                SeedWhatsAppFlowsCommand::class,
                DiagnoseWhatsAppCommand::class,
            ]);
        }
    }
}
