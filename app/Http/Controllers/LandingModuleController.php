<?php

namespace App\Http\Controllers;

use App\Base\Services\ImageUploader\ImageUploaderContract;
use App\Http\Controllers\Concerns\ManagesLandingCms;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingModule;
use App\Support\LandingImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Admin CMS for the module cards on the landing page (and the order of the customer module
 * launcher). Modules are defined by config/admin_modules.php, so admins edit and reorder
 * them but do not create or delete them; hide a module with the active switch.
 */
class LandingModuleController extends BaseController
{
    use ManagesLandingCms;

    public function __construct(protected ImageUploaderContract $imageUploader)
    {
    }

    public function index()
    {
        return Inertia::render('pages/landing-cms/modules/index');
    }

    public function list()
    {
        $defaultLocale = $this->cmsDefaultLocale();

        $modules = LandingModule::with('translations')->orderBy('sort_order')->orderBy('id')->get()
            ->map(function (LandingModule $module) use ($defaultLocale) {
                $translation = $module->translations->firstWhere('locale', $defaultLocale)
                    ?? $module->translations->firstWhere('locale', 'en')
                    ?? $module->translations->first();

                return [
                    'id' => $module->id,
                    'key' => $module->key,
                    'icon' => $module->icon,
                    'image_url' => $this->imageUrl($module->image),
                    'name' => $translation?->name ?? $module->key,
                    'tagline' => $translation?->tagline,
                    'is_active' => $module->is_active,
                    'translated_locales' => $module->translations->pluck('locale')->values(),
                ];
            });

        return response()->json(['results' => $modules]);
    }

    public function edit($id)
    {
        $module = LandingModule::with('translations')->findOrFail($id);

        return Inertia::render('pages/landing-cms/modules/edit', [
            'module' => [
                'id' => $module->id,
                'key' => $module->key,
                'icon' => $module->icon,
                'image_url' => $this->imageUrl($module->image),
                'screenshot_url' => $this->imageUrl($module->screenshot),
                'screenshot_is_mockup' => $module->screenshot_is_mockup,
                'cta_url' => $module->cta_url,
                'is_active' => $module->is_active,
            ],
            'translations' => $module->translations->keyBy('locale')->map(fn ($t) => [
                'name' => $t->name,
                'tagline' => $t->tagline,
                'cta_label' => $t->cta_label,
                'steps' => $t->steps ?? [],
            ]),
            'languages' => $this->cmsLanguages(),
            'defaultLocale' => $this->cmsDefaultLocale(),
            'aiEnabled' => $this->cmsAiEnabled(),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function update(Request $request, $id)
    {
        $module = LandingModule::findOrFail($id);
        $locales = $this->cmsLocaleCodes();
        $defaultLocale = $this->cmsDefaultLocale();

        $data = $request->validate([
            'icon' => 'nullable|string|max:100',
            'cta_url' => 'nullable|string|max:255',
            'is_active' => 'required|boolean',
            'image' => 'nullable|image|max:4096',
            'screenshot' => 'nullable|image|max:8192',
            'screenshot_is_mockup' => 'nullable|boolean',
            'translations' => 'required|array',
            'translations.*.name' => 'nullable|string|max:255',
            'translations.*.tagline' => 'nullable|string|max:255',
            'translations.*.cta_label' => 'nullable|string|max:100',
            'translations.*.steps' => 'nullable|array|max:8',
            'translations.*.steps.*.title' => 'nullable|string|max:150',
            'translations.*.steps.*.text' => 'nullable|string|max:500',
        ]);

        // The default language is the fallback for every other one, so it must always be filled in.
        if (blank($data['translations'][$defaultLocale]['name'] ?? null)) {
            return back()->withErrors(["translations.$defaultLocale.name" => 'The default language name is required.']);
        }

        DB::transaction(function () use ($request, $module, $data, $locales) {
            $module->fill([
                'icon' => $data['icon'] ?? null,
                'cta_url' => $data['cta_url'] ?? null,
                'is_active' => $data['is_active'],
                'screenshot_is_mockup' => (bool) ($data['screenshot_is_mockup'] ?? false),
            ]);

            if ($file = $request->file('image')) {
                $module->image = LandingImage::optimize($this->imageUploader->file($file)->saveSingleLandingPage(), 512, 85, true);
            }

            if ($file = $request->file('screenshot')) {
                $module->screenshot = LandingImage::optimize($this->imageUploader->file($file)->saveSingleLandingPage(), 1000, 82, true);
            }

            $module->save();

            foreach ($data['translations'] as $locale => $fields) {
                $locale = strtolower($locale);

                if (! in_array($locale, $locales, true)) {
                    continue;
                }

                if (blank($fields['name'] ?? null)) {
                    // An emptied tab means "no translation": fall back to the default language.
                    $module->translations()->where('locale', $locale)->delete();

                    continue;
                }

                $module->translations()->updateOrCreate(['locale' => $locale], [
                    'name' => $fields['name'],
                    'tagline' => $fields['tagline'] ?? null,
                    'cta_label' => $fields['cta_label'] ?? null,
                    'steps' => $this->cleanSteps($fields['steps'] ?? []),
                ]);
            }
        });

        return back()->with('successMessage', 'Module updated successfully.');
    }

    public function toggle($id)
    {
        $module = LandingModule::findOrFail($id);
        $module->update(['is_active' => ! $module->is_active]);

        return response()->json(['is_active' => $module->is_active]);
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array',
            'ids.*' => ['integer', Rule::exists('landing_modules', 'id')],
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $position => $id) {
                LandingModule::whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return response()->json(['status' => 'success']);
    }

    /** Drop blank steps so the public page never renders an empty row. */
    private function cleanSteps(array $steps): array
    {
        return collect($steps)
            ->map(fn ($step) => ['title' => trim($step['title'] ?? ''), 'text' => trim($step['text'] ?? '')])
            ->filter(fn ($step) => $step['title'] !== '' || $step['text'] !== '')
            ->values()
            ->all();
    }

    private function imageUrl(?string $image): ?string
    {
        return $image ? asset('storage/uploads/website/images/' . $image) : null;
    }
}
