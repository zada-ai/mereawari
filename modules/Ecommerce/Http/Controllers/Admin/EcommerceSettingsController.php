<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Config\Settings as EcommerceSettings;
use Modules\Ecommerce\Database\Seeders\EcommerceMobileAppModuleSeeder;

/**
 * @group Ecommerce-Admin-Settings
 *
 * Ecommerce module settings.
 */
class EcommerceSettingsController extends Controller
{
    public function index(): Response
    {
        $settings = Setting::query()->whereIn('name', EcommerceSettings::keys())->pluck('value', 'name')->toArray();

        foreach (EcommerceSettings::definitions() as $name => $definition) {
            $settings[$name] = $settings[$name] ?? $definition['value'];
        }

        return Inertia::render('ecommerce/admin/settings', [
            'settings' => $settings,
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $payload = $request->only(EcommerceSettings::keys());
        $baseEnabled = $this->isTruthy($payload['ecommerce-addon'] ?? get_settings('ecommerce-addon'));

        if (! $baseEnabled && ! \App\Http\Controllers\ModuleSettingsController::anyOtherModuleEnabled('ecommerce')) {
            return response()->json(['error' => 'At least one module must stay enabled. Enable another module before disabling Ecommerce.'], 422);
        }

        // Disabling the module must also clear the customer website flag.
        // The UI disables that toggle but can still submit the previous "on" value.
        if (! $baseEnabled) {
            $payload['ecommerce-user-web-addon'] = '0';
        }

        foreach ($payload as $name => $value) {
            if (! array_key_exists($name, EcommerceSettings::definitions())) {
                continue;
            }

            $definition = EcommerceSettings::definitions()[$name];

            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => EcommerceSettings::CATEGORY,
                    'value' => $this->normalizeValue($value),
                    'field' => $definition['field'],
                    'option_value' => $definition['option_value'] ?? null,
                    'group_name' => null,
                ]
            );
        }

        Setting::clearSettingsCache();
        EcommerceMobileAppModuleSeeder::sync();

        return response()->json(['successMessage' => 'Ecommerce settings updated successfully.'], 201);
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
