<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\VehicleType;
use App\Models\Admin\Zone;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Config\Settings as PharmacySettings;
use Modules\Pharmacy\Database\Seeders\PharmacyMobileAppModuleSeeder;
use Modules\Pharmacy\Services\PharmacyDriverEligibilityService;

/**
 * @group Pharmacy-Admin-Settings
 *
 * Pharmacy module settings.
 */
class PharmacySettingsController extends Controller
{
    public function __construct(
        private readonly PharmacyDriverEligibilityService $eligibility,
    ) {
    }

    public function index(): Response
    {
        $settings = Setting::query()->whereIn('name', PharmacySettings::keys())->pluck('value', 'name')->toArray();

        foreach (PharmacySettings::definitions() as $name => $definition) {
            $settings[$name] = $settings[$name] ?? $definition['value'];
        }

        return Inertia::render('pharmacy-delivery/admin/settings', [
            'settings' => $settings,
            'app_for' => env('APP_FOR'),
            'zones' => $this->eligibility->zonesWithDeliveryStatus(collect(get_user_location_ids(auth()->user()))->all()),
            'vehicle_types' => VehicleType::query()->orderBy('name')->get(['id', 'name']),
            'eligible_vehicle_type_ids' => $this->eligibility->eligibleVehicleTypeIds(),
        ]);
    }

    /**
     * Provision the ZoneType rows a zone needs for pharmacy orders to be dispatchable,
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

        $payload = $request->only(PharmacySettings::keys());
        $baseEnabled = $this->isTruthy($payload['pharmacy-delivery-addon'] ?? get_settings('pharmacy-delivery-addon'));

        if (! $baseEnabled && ! \App\Http\Controllers\ModuleSettingsController::anyOtherModuleEnabled('pharmacy')) {
            return response()->json(['error' => 'At least one module must stay enabled. Enable another module before disabling Pharmacy.'], 422);
        }

        // Disabling the module must also clear the customer website flag.
        // The UI disables that toggle but can still submit the previous "on" value.
        if (! $baseEnabled) {
            $payload['pharmacy-delivery-user-web-addon'] = '0';
        }

        foreach ($payload as $name => $value) {
            if (! array_key_exists($name, PharmacySettings::definitions())) {
                continue;
            }

            $definition = PharmacySettings::definitions()[$name];

            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => PharmacySettings::CATEGORY,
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
        PharmacyMobileAppModuleSeeder::sync();

        return response()->json(['successMessage' => 'Pharmacy settings updated successfully.'], 201);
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
