<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModuleSettingsController extends Controller
{
    /**
     * Render the module switcher settings page: one row per entry in
     * config('admin_modules'), each with its current enabled/installed state.
     */
    public function index(): Response
    {
        $modules = [];

        foreach (config('admin_modules', []) as $id => $module) {
            $installedCheck = $module['installed_check'] ?? null;
            $installed = ($module['core'] ?? false)
                ? true
                : ($installedCheck && class_exists($installedCheck) && Setting::query()->where('name', $module['setting_key'])->exists());

            $modules[] = [
                'id' => $id,
                'label' => $module['label'],
                'icon' => $module['icon'],
                'core' => (bool) ($module['core'] ?? false),
                'installed' => $installed,
                'enabled' => $installed && (int) get_settings($module['setting_key']) === 1,
                'settings_url' => $module['fallback_dashboard'] ?? null,
            ];
        }

        return Inertia::render('pages/module_settings/index', [
            'modules' => $modules,
        ]);
    }

    /**
     * Toggle any module by its id. The core Taxi & Delivery module and every
     * optional module (Food, Grocery, ...) are switched the same way from the
     * module-settings page. Note: this flips only the module's own addon switch;
     * a module's own settings page may run extra cascade logic (e.g. Food's
     * customer web addon) that this generic toggle does not.
     */
    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'module'  => 'required|string',
            'enabled' => 'required|boolean',
        ]);

        $id = $request->input('module');
        $modules = config('admin_modules', []);

        if (! isset($modules[$id])) {
            return response()->json(['error' => 'Unknown module.'], 422);
        }

        $module = $modules[$id];
        $settingKey = $module['setting_key'];
        $enabled = $request->boolean('enabled');

        if (! $enabled && ! self::anyOtherModuleEnabled($id)) {
            return response()->json([
                'error' => 'At least one module must stay enabled. Enable another module before disabling ' . $module['label'] . '.',
            ], 422);
        }

        Setting::updateOrCreate(
            ['name' => $settingKey],
            [
                'category' => 'customization_settings',
                'value' => $enabled ? '1' : '0',
                'field' => 'select',
                'option_value' => '{"yes":1,"no":0}',
            ]
        );

        Setting::clearSettingsCache();

        return response()->json([
            'successMessage' => $module['label'] . ' module updated successfully.',
        ]);
    }

    /**
     * True if some installed module other than $excludeId is currently enabled.
     * Shared by ModuleSettingsController and FoodSettingsController so neither
     * toggle can leave the admin panel with zero active modules.
     */
    public static function anyOtherModuleEnabled(string $excludeId): bool
    {
        foreach (config('admin_modules', []) as $id => $module) {
            if ($id === $excludeId) {
                continue;
            }

            $installedCheck = $module['installed_check'] ?? null;
            $installed = ($module['core'] ?? false)
                ? true
                : ($installedCheck && class_exists($installedCheck) && Setting::query()->where('name', $module['setting_key'])->exists());

            if ($installed && (int) get_settings($module['setting_key']) === 1) {
                return true;
            }
        }

        return false;
    }
}
