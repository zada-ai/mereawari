<?php

namespace Modules\WhatsApp\Actions;

use InvalidArgumentException;
use Modules\WhatsApp\Services\Intent\IntentDetectorInterface;
use Modules\WhatsApp\Services\Intent\KeywordIntentDetector;

class ActionRegistry
{
    /** @var array<string, ConversationActionInterface> */
    protected array $actions = [];

    public function __construct(?IntentDetectorInterface $detector = null)
    {
        $detector ??= app()->bound(IntentDetectorInterface::class)
            ? app(IntentDetectorInterface::class)
            : new KeywordIntentDetector;

        foreach ([
            new ReplyAction,
            new SetVariableAction,
            new GotoStepAction,
            new DetectIntentAction($detector),
            new EndAction,
            app(NormalizeLocationAction::class),
            app(ListVehiclesAction::class),
            app(SelectVehicleAction::class),
            app(CreateTaxiRideAction::class),
            app(RideStatusAction::class),
            app(CancelTaxiRideAction::class),
            app(ListTaxiServicesAction::class),
            app(RouteServiceAction::class),
            app(ListRentalPackagesAction::class),
            app(SelectRentalPackageAction::class),
            app(RouteScheduleAction::class),
            app(NormalizeScheduleDatetimeAction::class),
            app(ListLanguagesAction::class),
            app(ApplyLanguageAction::class),
            app(ListDeliveryServicesAction::class),
            app(ListDeliveryVehiclesAction::class),
            app(ListDeliveryRentalPackagesAction::class),
            app(ListGoodsTypesAction::class),
            app(ApplyGoodsTypeAction::class),
            app(CreateDeliveryRideAction::class),
            app(PromptRatingAction::class),
            app(SubmitRatingAction::class),
        ] as $action) {
            $this->actions[$action->code()] = $action;
        }
    }

    public function get(string $code): ConversationActionInterface
    {
        if (! isset($this->actions[$code])) {
            throw new InvalidArgumentException("Unknown conversation action: {$code}");
        }

        return $this->actions[$code];
    }

    public function has(string $code): bool
    {
        return isset($this->actions[$code]);
    }
}
