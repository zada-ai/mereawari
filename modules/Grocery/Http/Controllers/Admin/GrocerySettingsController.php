<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\VehicleType;
use App\Models\Admin\Zone;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Config\Settings as GrocerySettings;
use Modules\Grocery\Database\Seeders\GroceryMobileAppModuleSeeder;
use Modules\Grocery\Services\GroceryDriverEligibilityService;

/**
 * @group Grocery-Admin-Settings
 *
 * Grocery module settings.
 */
class GrocerySettingsController extends Controller
{
    public function __construct(
        private readonly GroceryDriverEligibilityService $eligibility,
    ) {
    }

    public function index(): Response
    {
        $settings = Setting::query()->whereIn('name', GrocerySettings::keys())->pluck('value', 'name')->toArray();

        foreach (GrocerySettings::definitions() as $name => $definition) {
            $settings[$name] = $settings[$name] ?? $definition['value'];
        }

        return Inertia::render('grocery-delivery/admin/settings', [
            'settings' => $settings,
            'app_for' => env('APP_FOR'),
            'zones' => $this->eligibility->zonesWithDeliveryStatus(collect(get_user_location_ids(auth()->user()))->all()),
            'vehicle_types' => VehicleType::query()->orderBy('name')->get(['id', 'name']),
            'eligible_vehicle_type_ids' => $this->eligibility->eligibleVehicleTypeIds(),
        ]);
    }

    /**
     * Provision the ZoneType rows a zone needs for grocery orders to be dispatchable,
     * without sending the admin through the taxi Set Price form.
     */
    public function enableZoneDelivery(Zone $zone): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $created = $this->eligibility->provisionZoneDelivery($zone);

        return response()->json([
            'successMessage' => $created > 0
                ? "Delivery enabled for {$zone->name} ({$created} vehicle type(s))."
                : "{$zone->name} already had delivery enabled for every vehicle type.",
        ], 201);
    }

    public function update(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $payload = $request->only(GrocerySettings::keys());
        $baseEnabled = $this->isTruthy($payload['grocery-delivery-addon'] ?? get_settings('grocery-delivery-addon'));

        if (! $baseEnabled && ! \App\Http\Controllers\ModuleSettingsController::anyOtherModuleEnabled('grocery')) {
            return response()->json(['error' => 'At least one module must stay enabled. Enable another module before disabling Grocery.'], 422);
        }

        // Disabling the module must also clear the customer website flag.
        // The UI disables that toggle but can still submit the previous "on" value.
        if (! $baseEnabled) {
            $payload['grocery-delivery-user-web-addon'] = '0';
        }

        foreach ($payload as $name => $value) {
            if (! array_key_exists($name, GrocerySettings::definitions())) {
                continue;
            }

            $definition = GrocerySettings::definitions()[$name];

            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => GrocerySettings::CATEGORY,
                    'value' => $this->normalizeValue($value),
                    'field' => $definition['field'],
                    'option_value' => $definition['option_value'] ?? null,
                    'group_name' => null,
                ]
            );
        }

        if ($request->has('eligible_vehicle_type_ids')) {
            $this->eligibility->syncEligibleVehicleTypes((array) $request->input('eligible_vehicle_type_ids', []));
        }

        Setting::clearSettingsCache();
        GroceryMobileAppModuleSeeder::sync();

        return response()->json(['successMessage' => 'Grocery settings updated successfully.'], 201);
    }

    private function normalizeValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return match ($value) {
            'true' => '1',
            'false' => '0',
            default => (string) $value,
        };
    }

    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }
}
