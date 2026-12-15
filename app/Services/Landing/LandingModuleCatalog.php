<?php

namespace App\Services\Landing;

use App\Models\Admin\LandingModule;
use App\Models\Admin\SingleLandingPage;
use App\Models\Languages;
use App\Models\Setting;

/**
 * The customer-facing list of modules (landing page cards, and later the module launcher):
 * CMS text and order from `landing_modules`, availability from config/admin_modules.php and
 * the admin addon switches.
 */
class LandingModuleCatalog
{
    /** @var array<string, array<int, array<string, mixed>>> built once per request and language */
    private array $memo = [];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forLocale(?string $locale): array
    {
        $default = strtolower(Languages::where('default_status', true)->value('code') ?? 'en');
        $chain = array_values(array_unique(array_filter([strtolower((string) $locale), $default, 'en'])));

        return $this->memo[implode(',', $chain)] ??= $this->build($chain);
    }

    private function build(array $chain): array
    {
        $comingSoon = $this->comingSoonLabel($chain);

        $items = [];

        foreach (LandingModule::with('translations')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() as $module) {
            $config = config("admin_modules.{$module->key}");

            if (! $config || ! $this->isAvailable($config)) {
                continue;
            }

            $translations = $module->translations->keyBy('locale');
            $translation = null;

            foreach ($chain as $candidate) {
                if ($translations->has($candidate)) {
                    $translation = $translations->get($candidate);
                    break;
                }
            }

            if (! $translation) {
                continue;
            }

            $url = $this->url($config, $module->cta_url);

            $items[] = [
                'key' => $module->key,
                'name' => $translation->name,
                'tagline' => $translation->tagline,
                'steps' => $translation->steps ?? [],
                'cta_label' => $translation->cta_label,
                'icon' => $module->icon ?: ($config['icon'] ?? null),
                'image_url' => $module->image ? asset('storage/uploads/website/images/' . $module->image) : null,
                'screenshot_is_mockup' => (bool) $module->screenshot_is_mockup,
                'screenshot_url' => $module->screenshot ? asset('storage/uploads/website/images/' . $module->screenshot) : null,
                'url' => $url,
                // Paths that belong to this module (for the "current module" highlight).
                'paths' => $config['storefront_paths'] ?? array_filter([$url]),
                'ready' => $ready = $url !== null && $this->isReady($module->key, $config),
                // Has a customer website that is not usable yet (not built, or its web addon is off).
                'coming_soon' => $url !== null && ! $ready,
                'coming_soon_label' => $comingSoon,
            ];
        }

        return $items;
    }

    /** Installed and switched on. Taxi is the core product, so it is always listed. */
    private function isAvailable(array $config): bool
    {
        if ($config['core'] ?? false) {
            return true;
        }

        $installedCheck = $config['installed_check'] ?? null;

        if (! $installedCheck || ! class_exists($installedCheck) || ! Setting::query()->where('name', $config['setting_key'])->exists()) {
            return false;
        }

        return (int) get_settings($config['setting_key']) === 1;
    }

    private function url(array $config, ?string $override): ?string
    {
        return filled($override) ? $override : ($config['storefront_route'] ?? null);
    }

    /** The "coming soon" wording an admin set on the landing page, in the best available language. */
    private function comingSoonLabel(array $chain): ?string
    {
        $pages = SingleLandingPage::whereIn('locale', $chain)->get()->keyBy(fn ($page) => strtolower($page->locale));

        foreach ($chain as $locale) {
            $label = $pages->get($locale)?->modules_coming_soon;

            if (filled($label)) {
                return $label;
            }
        }

        return null;
    }

    /** A card is clickable only when the module's customer website exists and is switched on. */
    private function isReady(string $key, array $config): bool
    {
        if ($key === 'taxi') {
            return (int) get_settings('enable_web_booking_feature') === 1;
        }

        if (! ($config['storefront_ready'] ?? false)) {
            return false;
        }

        $webKey = $config['user_web_setting_key'] ?? null;

        return $webKey === null || (int) get_settings($webKey) === 1;
    }
}
