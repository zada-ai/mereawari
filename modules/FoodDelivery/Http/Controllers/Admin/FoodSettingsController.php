<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\VehicleType;
use App\Models\Admin\Zone;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Config\Settings as FoodSettings;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryMobileAppModuleSeeder;
use Modules\FoodDelivery\Services\FoodDriverEligibilityService;

/**
 * @group Food-Admin-Settings
 *
 * Food delivery module settings and eligible driver vehicle types.
 */
class FoodSettingsController extends Controller
{
    /**
     * Render the food delivery settings Inertia page with current values and vehicle types.
     */
    public function index(): Response
    {
        $settings = Setting::query()
            ->whereIn('name', FoodSettings::keys())
            ->pluck('value', 'name')
            ->toArray();

        foreach (FoodSettings::definitions() as $name => $definition) {
            $settings[$name] = $settings[$name] ?? $definition['value'];
        }

        $eligibility = app(FoodDriverEligibilityService::class);

        return Inertia::render('food-delivery/admin/settings', [
            'settings' => $settings,
            'app_for' => env('APP_FOR'),
            'vehicle_types' => VehicleType::query()->orderBy('name')->get(['id', 'name']),
            'eligible_vehicle_type_ids' => $eligibility->eligibleVehicleTypeIds(),
            'zones' => $eligibility->zonesWithDeliveryStatus(collect(get_user_location_ids(auth()->user()))->all()),
        ]);
    }

    /**
     * Provision the ZoneType rows a zone needs for food orders to be dispatchable,
     * without sending the admin through the taxi Set Price form. See
     * FoodDriverEligibilityService::provisionZoneDelivery() for what gets created.
     */
    public function enableZoneDelivery(Zone $zone): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ], 403);
        }

        $created = app(FoodDriverEligibilityService::class)->provisionZoneDelivery($zone);

        return response()->json([
            'successMessage' => $created > 0
                ? "Delivery enabled for {$zone->name} ({$created} vehicle type(s))."
                : "{$zone->name} already had delivery enabled for every eligible vehicle type.",
        ], 201);
    }

    /**
     * Persist food delivery settings, sync mobile module flags, and optional vehicle eligibility.
     */
    public function update(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ], 403);
        }

        $payload = $request->only(FoodSettings::keys());

        $baseEnabled = $this->isTruthy($payload['food-delivery-addon'] ?? get_settings('food-delivery-addon'));

        if (! $baseEnabled && ! \App\Http\Controllers\ModuleSettingsController::anyOtherModuleEnabled('food')) {
            return response()->json([
                'error' => 'At least one module must stay enabled. Enable another module before disabling Food Delivery.',
            ], 422);
        }

        // Disabling the module must also clear the customer website flag.
        // The UI disables that toggle but can still submit the previous "on" value.
        if (! $baseEnabled) {
            $payload['food-delivery-user-web-addon'] = '0';
        }

        foreach ($payload as $name => $value) {
            if (! array_key_exists($name, FoodSettings::definitions())) {
                continue;
            }

            $definition = FoodSettings::definitions()[$name];

            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => FoodSettings::CATEGORY,
                    'value' => $this->normalizeValue($name, $value),
                    'field' => $definition['field'],
                    'option_value' => $definition['option_value'] ?? null,
                    'group_name' => null,
                ]
            );
        }

        Setting::clearSettingsCache();

        FoodDeliveryMobileAppModuleSeeder::sync();

        $this->syncCancellationPolicyFromSettings($payload);

        if ($request->has('eligible_vehicle_type_ids')) {
            app(FoodDriverEligibilityService::class)->syncEligibleVehicleTypes(
                (array) $request->input('eligible_vehicle_type_ids', [])
            );
        }

        return response()->json([
            'successMessage' => 'Food delivery settings updated successfully.',
        ], 201);
    }

    /**
     * Coerce setting values to the string form stored in the settings table.
     */
    private function normalizeValue(string $name, mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === 'true') {
            return '1';
        }

        if ($value === 'false') {
            return '0';
        }

        return (string) $value;
    }

    /**
     * Whether a submitted setting value should be treated as enabled/true.
     */
    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }

    /**
     * Mirror accept-timeout settings onto the default cancellation policy when present.
     *
     * @param  array<string, mixed>  $payload
     */
    private function syncCancellationPolicyFromSettings(array $payload): void
    {
        $policy = \Modules\FoodDelivery\Models\FoodCancellationPolicy::query()
            ->where('is_default', true)
            ->first();

        if (! $policy) {
            return;
        }

        $updates = [];

        if (array_key_exists('food_order_auto_cancel_mins', $payload)) {
            $updates['accept_timeout_mins'] = max(1, (int) $payload['food_order_auto_cancel_mins']);
        }

        if ($updates !== []) {
            $policy->update($updates);
        }
    }
}
