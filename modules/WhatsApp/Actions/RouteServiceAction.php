<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class RouteServiceAction implements ConversationActionInterface
{
    /**
     * Default service-type → first-step routing (taxi/delivery initial service menu).
     *
     * @var array<string, string>
     */
    protected array $defaultRoutes = [
        'normal' => 'ask_pickup',
        'rental' => 'ask_pickup_rental',
    ];

    public function code(): string
    {
        return 'route_service';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $serviceType = mb_strtolower(trim((string) ($variables['service_type'] ?? '')));

        $routes = data_get($step->action_config, 'routes');
        $routes = is_array($routes) && $routes !== [] ? $routes : $this->defaultRoutes;

        $target = $routes[$serviceType] ?? null;

        if (! $target) {
            // Unrecognized reply — the menu only ever offers known services, so
            // this means a garbled/typed reply. Re-show the menu rather than fail silently.
            return ActionResult::ok('ask_service', [
                'Please choose a service from the list.',
            ]);
        }

        return ActionResult::ok($target, [], ['service_type' => $serviceType]);
    }
}
