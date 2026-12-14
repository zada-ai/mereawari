<?php

namespace App\Http\Controllers;

use App\Base\Services\ImageUploader\ImageUploaderContract;
use App\Http\Controllers\Concerns\ManagesLandingCms;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingItem;
use App\Models\Admin\LandingSection;
use App\Models\Admin\Zone;
use App\Support\LandingImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Admin CMS for the sections of the landing page: show/hide, order, and the generic editor
 * (language tabs, repeatable items) for the sections defined in config/landing_sections.php.
 * The original "legacy" blocks are only listed here; their content stays on its own screen.
 */
class LandingSectionController extends BaseController
{
    use ManagesLandingCms;

    public function __construct(protected ImageUploaderContract $imageUploader)
    {
    }

    public function index()
    {
        return Inertia::render('pages/landing-cms/sections/index');
    }

    public function list()
    {
        $sections = LandingSection::orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (LandingSection $section) => config("landing_sections.{$section->key}") !== null)
            ->map(function (LandingSection $section) {
                $config = config("landing_sections.{$section->key}");

                return [
                    'id' => $section->id,
                    'key' => $section->key,
                    'label' => $config['label'] ?? $section->key,
                    'description' => $config['description'] ?? null,
                    'legacy' => (bool) ($config['legacy'] ?? false),
                    'fixed' => (bool) ($config['fixed'] ?? false),
                    'standalone' => (bool) ($config['standalone'] ?? false),
                    'edit_url' => ($config['legacy'] ?? false) ? ($config['edit_url'] ?? null) : "/landing-sections/edit/{$section->id}",
                    'is_active' => $section->is_active,
                ];
            })->sortBy(fn (array $section) => $section['fixed'] ? 0 : ($section['standalone'] ? 2 : 1))->values();

        return response()->json(['results' => $sections]);
    }

    public function edit($id)
    {
        $section = LandingSection::with(['translations', 'items.translations'])->findOrFail($id);
        $config = $this->editableConfig($section);

        return Inertia::render('pages/landing-cms/sections/edit', [
            'section' => [
                'id' => $section->id,
                'key' => $section->key,
                'label' => $config['label'] ?? $section->key,
                'description' => $config['description'] ?? null,
                'fixed' => (bool) (($config['fixed'] ?? false) || ($config['standalone'] ?? false)),
                'is_active' => $section->is_active,
            ],
            'sectionFields' => $config['section_fields'] ?? [],
            'sectionExtra' => $config['section_extra'] ?? [],
            'extraOptions' => $this->extraOptions($config['section_extra'] ?? []),
            'settingImages' => $this->settingImages($config['section_extra'] ?? [], $section->settings ?? []),
            'settings' => $section->settings ?? [],
            'itemConfig' => $config['item'] ?? null,
            'translations' => $section->translations->keyBy('locale')->map(fn ($t) => [
                'title' => $t->title,
                'subtitle' => $t->subtitle,
                'extra' => $t->extra ?? [],
            ]),
            'items' => $section->items->map(fn (LandingItem $item) => [
                'id' => $item->id,
                'icon' => $item->icon,
                'image_url' => $item->image ? asset('storage/uploads/website/images/' . $item->image) : null,
                'link' => $item->link,
                'value' => $item->value,
                'is_active' => $item->is_active,
                'translations' => $item->translations->keyBy('locale')->map(fn ($t) => [
                    'title' => $t->title,
                    'text' => $t->text,
                    'extra' => $t->extra ?? [],
                ]),
            ])->values(),
            'languages' => $this->cmsLanguages(),
            'defaultLocale' => $this->cmsDefaultLocale(),
            'aiEnabled' => $this->cmsAiEnabled(),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function update(Request $request, $id)
    {
        $section = LandingSection::findOrFail($id);
        $config = $this->editableConfig($section);
        $itemConfig = $config['item'] ?? null;
        $locales = $this->cmsLocaleCodes();
        $default = $this->cmsDefaultLocale();

        $data = $request->validate([
            'is_active' => 'required|boolean',
            'translations' => 'nullable|array',
            'translations.*.title' => 'nullable|string|max:255',
            'translations.*.subtitle' => 'nullable|string|max:1000',
            'translations.*.extra' => 'nullable|array',
            'translations.*.extra.*' => 'nullable|string|max:255',
            'settings' => 'nullable|array',
            'settings.*' => 'nullable',
            'settings.*.*' => 'nullable|string|max:100',
            'section_images' => 'nullable|array',
            'section_images.*' => 'nullable|image|max:6144',
            'items' => 'nullable|array|max:' . ($itemConfig['max'] ?? 20),
            'items.*.id' => 'nullable|integer',
            'items.*.icon' => 'nullable|string|max:100',
            'items.*.link' => 'nullable|string|max:255',
            'items.*.value' => 'nullable|string|max:100',
            'items.*.is_active' => 'required|boolean',
            'items.*.image' => 'nullable|image|max:4096',
            'items.*.translations' => 'nullable|array',
            'items.*.translations.*.title' => 'nullable|string|max:255',
            'items.*.translations.*.text' => 'nullable|string|max:2000',
            'items.*.translations.*.extra' => 'nullable|array',
            'items.*.translations.*.extra.*' => 'nullable|string|max:255',
        ]);

        $fields = $itemConfig['fields'] ?? [];
        $itemExtraDefs = $itemConfig['extra'] ?? [];

        foreach ($data['items'] ?? [] as $index => $item) {
            if (in_array('title', $fields, true) && blank($item['translations'][$default]['title'] ?? null)) {
                return back()->withErrors(["items.$index.translations.$default.title" => 'The default language label is required for every item.']);
            }
        }

        DB::transaction(function () use ($request, $section, $data, $locales, $fields, $config, $itemExtraDefs) {
            // Shared (non-translatable) extras live in settings, the rest per language.
            $extra = $config['section_extra'] ?? [];
            $sharedKeys = array_keys(array_filter($extra, fn ($field) => ! ($field['translatable'] ?? true)));
            $translatedKeys = array_keys(array_filter($extra, fn ($field) => $field['translatable'] ?? true));

            $settings = $section->settings ?? [];

            foreach ($sharedKeys as $key) {
                $field = $extra[$key];
                $value = $data['settings'][$key] ?? null;
                $type = $field['type'] ?? 'text';

                if ($type === 'image') {
                    // Keep the current picture unless a new one was uploaded.
                    if ($file = $request->file("section_images.$key")) {
                        $settings[$key] = LandingImage::optimize($this->imageUploader->file($file)->saveSingleLandingPage(), 1200, 82, true);
                    }

                    continue;
                }

                if ($type === 'multiselect') {
                    // Only ids that really are options; an empty list means "all".
                    $valid = array_column($this->extraOptions([$key => $field])[$key] ?? [], 'value');
                    $settings[$key] = array_values(array_intersect((array) $value, $valid));

                    continue;
                }

                $value = is_array($value) ? '' : (string) ($value ?? '');

                if ($type === 'select') {
                    // A select only accepts its own options; anything else keeps the old value.
                    $options = $field['options'] ?? [];

                    if (! array_key_exists($value, $options)) {
                        $value = $settings[$key] ?? array_key_first($options);
                    }
                }

                if ($type === 'color') {
                    // Only a plain #rrggbb value; anything else keeps the current colour.
                    $value = preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : ($settings[$key] ?? '');
                }

                // Link fields only take web addresses, site paths or anchors (never javascript: and the like).
                if ($type === 'text' && preg_match('/(url|link|ios|android|website)$/', $key) && $value !== '' && ! preg_match('~^(https?://|/|#)~i', $value)) {
                    $value = $settings[$key] ?? '';
                }

                if ($type === 'number') {
                    $value = is_numeric($value) ? (string) max(0, (int) $value) : '';
                }

                $settings[$key] = $value;
            }

            $section->update(['is_active' => ($config['fixed'] ?? false) || ($config['standalone'] ?? false) ? true : $data['is_active'], 'settings' => $settings ?: null]);

            foreach ($data['translations'] ?? [] as $locale => $values) {
                $locale = strtolower($locale);

                if (! in_array($locale, $locales, true)) {
                    continue;
                }

                $translatedExtra = array_filter(
                    array_intersect_key($values['extra'] ?? [], array_flip($translatedKeys)),
                    fn ($value) => filled($value)
                );

                if (blank($values['title'] ?? null) && blank($values['subtitle'] ?? null) && ! $translatedExtra) {
                    $section->translations()->where('locale', $locale)->delete();

                    continue;
                }

                $section->translations()->updateOrCreate(['locale' => $locale], [
                    'title' => $values['title'] ?? null,
                    'subtitle' => $values['subtitle'] ?? null,
                    'extra' => $translatedExtra ?: null,
                ]);
            }

            $keep = [];

            foreach (array_values($data['items'] ?? []) as $position => $values) {
                $item = isset($values['id']) ? $section->items()->whereKey($values['id'])->first() : null;
                $item ??= new LandingItem(['landing_section_id' => $section->id]);

                $item->fill([
                    'sort_order' => $position,
                    'is_active' => $values['is_active'],
                    'icon' => in_array('icon', $fields, true) ? ($values['icon'] ?? null) : null,
                    'link' => in_array('link', $fields, true) ? ($values['link'] ?? null) : null,
                    'value' => in_array('value', $fields, true) ? ($values['value'] ?? null) : null,
                ]);

                if (in_array('image', $fields, true) && ($file = $request->file("items.$position.image"))) {
                    $item->image = LandingImage::optimize($this->imageUploader->file($file)->saveSingleLandingPage(), 1200, 82, true);
                }

                $item->save();
                $keep[] = $item->id;

                foreach ($values['translations'] ?? [] as $locale => $texts) {
                    $locale = strtolower($locale);

                    if (! in_array($locale, $locales, true)) {
                        continue;
                    }

                    $itemExtra = array_filter(
                        array_intersect_key($texts['extra'] ?? [], $itemExtraDefs),
                        fn ($value) => filled($value)
                    );

                    if (blank($texts['title'] ?? null) && blank($texts['text'] ?? null) && ! $itemExtra) {
                        $item->translations()->where('locale', $locale)->delete();

                        continue;
                    }

                    $item->translations()->updateOrCreate(['locale' => $locale], [
                        'title' => $texts['title'] ?? null,
                        'text' => $texts['text'] ?? null,
                        'extra' => $itemExtra ?: null,
                    ]);
                }
            }

            $section->items()->whereNotIn('id', $keep)->delete();
        });

        return back()->with('successMessage', 'Section updated successfully.');
    }

    public function toggle($id)
    {
        $section = LandingSection::findOrFail($id);
        $section->update(['is_active' => ! $section->is_active]);

        return response()->json(['is_active' => $section->is_active]);
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array',
            'ids.*' => ['integer', Rule::exists('landing_sections', 'id')],
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $position => $id) {
                LandingSection::whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return response()->json(['status' => 'success']);
    }

    /**
     * Public URLs of the image extras: [fieldKey => url|null].
     *
     * @return array<string, ?string>
     */
    private function settingImages(array $extra, array $settings): array
    {
        $urls = [];

        foreach ($extra as $key => $field) {
            if (($field['type'] ?? null) === 'image') {
                $urls[$key] = ! empty($settings[$key]) ? asset('storage/uploads/website/images/' . $settings[$key]) : null;
            }
        }

        return $urls;
    }

    /**
     * Choices for 'options_source' fields: [fieldKey => [['value' => id, 'label' => text], ...]].
     *
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    private function extraOptions(array $extra): array
    {
        $options = [];
        $default = $this->cmsDefaultLocale();

        foreach ($extra as $key => $field) {
            if (($field['options_source'] ?? null) === 'zones') {
                $options[$key] = Zone::where('active', true)->orderBy('name')->get()->map(fn (Zone $zone) => [
                    'value' => (string) $zone->id,
                    'label' => data_get(json_decode((string) $zone->translation_dataset, true), "$default.name") ?: $zone->name,
                ])->all();
            }
        }

        return $options;
    }

    /** The generic editor only handles sections that are defined with fields in the config. */
    private function editableConfig(LandingSection $section): array
    {
        $config = config("landing_sections.{$section->key}");

        abort_if($config === null || ($config['legacy'] ?? false), 404);

        return $config;
    }
}
