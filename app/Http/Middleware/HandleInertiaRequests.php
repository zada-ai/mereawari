<?php

namespace App\Http\Middleware;

use App\Services\Landing\LandingModuleCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;


class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => [
                'user' => Inertia::always(fn () => $this->sharedAuthUser($request)),
            ],
            'csrf_token' => fn () => csrf_token(),
            'flash' => [
                'successMessage' => $request->session()->get('successMessage'),
                'error' => $request->session()->get('error'),
            ],
            'adminModules' => fn () => $this->adminModules(),
            'moduleStatus' => fn () => $this->moduleStatus(),
            'customerModules' => fn () => $this->customerModules(),
            'taxiDeliveryAddonEnabled' => fn () => (int) get_settings('taxi-delivery-addon') === 1,
            'foodDeliveryAddonEnabled' => fn () => (int) get_settings('food-delivery-addon') === 1,
            'foodUserWebAddonEnabled' => fn () => (int) get_settings('food-delivery-user-web-addon') === 1,
            'groceryDeliveryAddonEnabled' => fn () => (int) get_settings('grocery-delivery-addon') === 1,
            'groceryUserWebAddonEnabled' => fn () => (int) get_settings('grocery-delivery-user-web-addon') === 1,
            'pharmacyDeliveryAddonEnabled' => fn () => (int) get_settings('pharmacy-delivery-addon') === 1,
            'pharmacyUserWebAddonEnabled' => fn () => (int) get_settings('pharmacy-delivery-user-web-addon') === 1,
            'ecommerceDeliveryAddonEnabled' => fn () => (int) get_settings('ecommerce-addon') === 1,
            'ecommerceUserWebAddonEnabled' => fn () => (int) get_settings('ecommerce-user-web-addon') === 1,
            'courierDeliveryAddonEnabled' => fn () => (int) get_settings('courier-delivery-addon') === 1,
            'whatsappAddonEnabled' => fn () => (int) get_settings('whatsapp-addon') === 1,
            'whatsappModuleInstalled' => fn () => $this->whatsappModuleInstalled(),
        ]);
    }

    /**
     * Admin panel module switcher, built from config('admin_modules'). A module is listed
     * when it's core (Taxi) or its installed_check class exists; disabled modules stay in
     * the switcher (pointed at their fallback/settings page) so admins can re-enable them.
     *
     * @return array<int, array<string, string>>
     */
    protected function adminModules(): array
    {
        $modules = [];

        foreach (config('admin_modules', []) as $id => $module) {
            if (! $this->isModuleInstalled($module)) {
                continue;
            }

            $enabled = (int) get_settings($module['setting_key']) === 1;

            $modules[] = [
                'id' => $id,
                'label' => $module['label'],
                'icon' => $module['icon'],
                'dashboard' => $enabled ? $module['dashboard'] : $module['fallback_dashboard'],
            ];
        }

        return $modules;
    }

    /**
     * Enabled/installed state per module id, keyed for quick lookup (e.g. validating
     * "at least one module must stay enabled" without re-querying settings per module).
     *
     * @return array<string, array{enabled: bool, installed: bool}>
     */
    protected function moduleStatus(): array
    {
        $status = [];

        foreach (config('admin_modules', []) as $id => $module) {
            $installed = $this->isModuleInstalled($module);

            $status[$id] = [
                'enabled' => $installed && (int) get_settings($module['setting_key']) === 1,
                'installed' => $installed,
            ];
        }

        return $status;
    }

    /**
     * Modules for the customer-facing launcher (landing page and storefront headers): CMS
     * name, icon and order from the landing CMS, availability from config('admin_modules')
     * and the addon switches. Courier has no customer website, so only modules with a link
     * are listed; one whose website is not usable yet comes back as "coming soon".
     *
     * @return array<int, array<string, mixed>>
     */
    protected function customerModules(): array
    {
        return array_values(array_filter(
            app(LandingModuleCatalog::class)->forLocale(session('selectedLocale')),
            fn (array $module) => $module['url'] !== null
        ));
    }

    private function isModuleInstalled(array $module): bool
    {
        $installedCheck = $module['installed_check'] ?? null;

        return $module['core'] ?? false
            ? true
            : ($installedCheck && class_exists($installedCheck) && \App\Models\Setting::query()->where('name', $module['setting_key'])->exists());
    }

    protected function whatsappModuleInstalled(): bool
    {
        return class_exists(\Modules\WhatsApp\WhatsAppServiceProvider::class)
            && \App\Models\Setting::query()->where('name', 'whatsapp-addon')->exists();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function sharedAuthUser(Request $request): ?array
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'gender' => $user->gender,
            'profile_picture' => $user->profile_picture,
            'timezone' => $user->timezone ?: config('app.timezone'),
        ];
    }




}
