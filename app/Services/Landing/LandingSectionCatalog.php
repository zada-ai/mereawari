<?php

namespace App\Services\Landing;

use App\Models\Admin\LandingSection;
use App\Models\Admin\Zone;
use App\Models\Languages;
use Illuminate\Support\Collection;

/**
 * Landing page sections for the public page: visibility and order from `landing_sections`,
 * texts in the best available language (requested, then default, then English).
 */
class LandingSectionCatalog
{
    /**
     * Every section of config/landing_sections.php, keyed by section key. A section with no
     * row yet (added to the config later) counts as active and goes last.
     *
     * @return array<string, array<string, mixed>>
     */
    public function forLocale(?string $locale): array
    {
        $chain = $this->chain($locale);
        $rows = LandingSection::with(['translations', 'items.translations'])->get()->keyBy('key');
        $result = [];

        foreach (array_keys(config('landing_sections', [])) as $index => $key) {
            $row = $rows->get($key);

            $result[$key] = [
                'key' => $key,
                'active' => $row ? $row->is_active : true,
                'order' => $row ? $row->sort_order : 1000 + $index,
                'title' => null,
                'subtitle' => null,
                'extra' => [],
                'settings' => [],
                'images' => [],
                'data' => [],
                'items' => [],
            ];

            if (! $row) {
                continue;
            }

            $translation = $this->pick($row->translations, $chain);
            $result[$key]['title'] = $translation?->title;
            $result[$key]['subtitle'] = $translation?->subtitle;
            $result[$key]['extra'] = $translation?->extra ?? [];
            $result[$key]['settings'] = $row->settings ?? [];

            foreach (config("landing_sections.$key.section_extra", []) as $field => $definition) {
                if (($definition['type'] ?? null) === 'image' && ! empty($row->settings[$field])) {
                    $result[$key]['images'][$field] = asset('storage/uploads/website/images/' . $row->settings[$field]);
                }
            }

            if ($key === 'zones') {
                $zones = $this->zoneNames($row->settings ?? [], $chain);
                $result[$key]['data'] = ['zones' => $zones];
                $result[$key]['active'] = $result[$key]['active'] && count($zones) >= max(1, (int) (($row->settings['min_zones'] ?? '') ?: 2));
            }

            if ($key === 'referral') {
                $result[$key]['active'] = $result[$key]['active'] && $this->referralEnabled();
            }

            foreach ($row->items as $item) {
                if (! $item->is_active) {
                    continue;
                }

                $itemTranslation = $this->pick($item->translations, $chain);

                $result[$key]['items'][] = [
                    'id' => $item->id,
                    'icon' => $item->icon,
                    'image_url' => $item->image ? asset('storage/uploads/website/images/' . $item->image) : null,
                    'link' => $item->link,
                    'value' => $item->value,
                    'title' => $itemTranslation?->title,
                    'text' => $itemTranslation?->text,
                    'extra' => $itemTranslation?->extra ?? [],
                ];
            }
        }

        return $result;
    }

    /**
     * Names of the zones the zones section lists: active zones, limited to the ticked ones.
     *
     * @return array<int, string>
     */
    public function zoneNames(array $settings, array $chain): array
    {
        $query = Zone::where('active', true)->orderBy('name');
        $ids = array_filter((array) ($settings['zone_ids'] ?? []));

        if ($ids) {
            $query->whereIn('id', $ids);
        }

        return $query->get()->map(function (Zone $zone) use ($chain) {
            $dataset = json_decode((string) $zone->translation_dataset, true) ?: [];

            foreach ($chain as $locale) {
                if (filled(data_get($dataset, "$locale.name"))) {
                    return data_get($dataset, "$locale.name");
                }
            }

            return $zone->name;
        })->values()->all();
    }

    private function referralEnabled(): bool
    {
        return (int) get_settings('enable_user_referral_earnings_value') === 1
            || (int) get_settings('enable_driver_referral_earnings') === 1;
    }

    /** @return array<int, string> */
    private function chain(?string $locale): array
    {
        $default = strtolower(Languages::where('default_status', true)->value('code') ?? 'en');

        return array_values(array_unique(array_filter([strtolower((string) $locale), $default, 'en'])));
    }

    private function pick(Collection $translations, array $chain): mixed
    {
        $byLocale = $translations->keyBy('locale');

        foreach ($chain as $locale) {
            if ($byLocale->has($locale)) {
                return $byLocale->get($locale);
            }
        }

        return null;
    }
}
