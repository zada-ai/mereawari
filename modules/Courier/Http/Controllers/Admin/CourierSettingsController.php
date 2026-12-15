<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\VehicleType;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Config\Settings as CourierSettings;
use Modules\Courier\Database\Seeders\CourierMobileAppModuleSeeder;
use Modules\Courier\Models\CourierDeliveryVehicleType;

/**
 * @group Courier-Admin-Settings
 *
 * Courier module settings and vehicle-type eligibility.
 */
class CourierSettingsController extends Controller
{
    public function index(): Response
    {
        $settings = Setting::query()->whereIn('name', CourierSettings::keys())->pluck('value', 'name')->toArray();

        foreach (CourierSettings::definitions() as $name => $definition) {
            $settings[$name] = $settings[$name] ?? $definition['value'];
        }

        return Inertia::render('courier/admin/settings', [
            'settings' => $settings,
            'app_for' => env('APP_FOR'),
            'vehicle_types' => VehicleType::query()->orderBy('name')->get(['id', 'name']),
            'eligible_vehicle_type_ids' => CourierDeliveryVehicleType::query()->pluck('vehicle_type_id')->values(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $request->validate([
            'settings' => ['required', 'array'],
            'settings.courier_pool_radius_km' => ['nullable', 'numeric', 'min:0.5'],
            'settings.courier_pool_max_radius_km' => ['nullable', 'numeric', 'min:0.5'],
            'settings.courier_pool_expiry_minutes' => ['nullable', 'integer', 'min:1'],
            'settings.courier_arrival_enforcement' => ['nullable', 'in:soft,strict'],
            'settings.courier_arrival_radius_m' => ['nullable', 'integer', 'min:10', 'max:2000'],
            'settings.courier_arrival_max_accuracy_m' => ['nullable', 'integer', 'min:20', 'max:2000'],
            'settings.courier_cod_payout_hold_hours' => ['nullable', 'integer', 'min:0', 'max:720'],
            'settings.courier_callout_fee_percent' => ['nullable', 'numeric', 'between:0,100'],
            'settings.courier_callout_max_per_day' => ['nullable', 'integer', 'min:0', 'max:100'],
            'settings.courier_cancel_fee_percent' => ['nullable', 'numeric', 'between:0,100'],
            'settings.courier_cancel_fee_min' => ['nullable', 'numeric', 'min:0'],
            'settings.courier_cancel_fee_max' => ['nullable', 'numeric', 'min:0'],
            'settings.courier_cancel_free_minutes' => ['nullable', 'integer', 'min:0', 'max:120'],
            'settings.courier_push_max_drivers' => ['nullable', 'integer', 'min:0', 'max:500'],
            'settings.courier_push_cooldown_minutes' => ['nullable', 'integer', 'min:0', 'max:120'],
            'settings.courier_pool_radius_step_km' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'settings.courier_pool_widen_after_minutes' => ['nullable', 'integer', 'min:1'],
            'settings.courier_max_active_jobs_per_driver' => ['nullable', 'integer', 'min:1', 'max:50'],
            'settings.courier_release_free_window_minutes' => ['nullable', 'integer', 'min:0'],
            'settings.courier_release_penalty_amount' => ['nullable', 'numeric', 'min:0'],
            'settings.courier_max_stops_per_job' => ['nullable', 'integer', 'min:2', 'max:50'],
            'settings.courier_max_parcels_per_job' => ['nullable', 'integer', 'min:1', 'max:200'],
            'settings.courier_distance_factor' => ['nullable', 'numeric', 'min:1', 'max:3'],
            'settings.courier_service_tax_percent' => ['nullable', 'numeric', 'between:0,100'],
            'settings.courier_return_fee_percent' => ['nullable', 'numeric', 'between:0,1000'],
            'settings.courier_return_fee_min' => ['nullable', 'numeric', 'min:0'],
            'settings.courier_tracking_expiry_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'settings.courier_tip_presets' => ['nullable', 'string', 'max:100', 'regex:/^[0-9.,\s]*$/'],
            'settings.courier_tip_max_amount' => ['nullable', 'numeric', 'min:0'],
            'settings.courier_default_dispatch_mode' => ['nullable', 'in:pool'],
            'vehicle_type_ids' => ['nullable', 'array'],
            'vehicle_type_ids.*' => ['string', 'exists:vehicle_types,id'],
        ]);

        // Only known keys are writable; anything else in the payload is ignored.
        $allowed = CourierSettings::definitions();
        foreach ((array) $request->input('settings') as $name => $value) {
            if (! isset($allowed[$name])) {
                continue;
            }

            Setting::query()->updateOrCreate(
                ['name' => $name],
                [
                    'category' => CourierSettings::CATEGORY,
                    'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
                    'field' => $allowed[$name]['field'],
                    'option_value' => $allowed[$name]['option_value'] ?? null,
                ]
            );
        }

        if ($request->has('vehicle_type_ids')) {
            CourierDeliveryVehicleType::query()->delete();
            foreach (array_unique((array) $request->input('vehicle_type_ids')) as $id) {
                CourierDeliveryVehicleType::query()->create(['vehicle_type_id' => $id]);
            }
        }

        Setting::clearSettingsCache();

        // The customer app's service list follows the module / visibility switches.
        CourierMobileAppModuleSeeder::sync();

        return response()->json(['successMessage' => 'Courier settings saved.']);
    }
}
