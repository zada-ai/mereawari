<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ManagesLandingCms;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Models\CourierParcelCategory;

/**
 * @group Courier-Admin-Categories
 *
 * "What are you sending?" categories: translated name, image, flat surcharge, blocked flag.
 */
class CourierCategoryController extends Controller
{
    use ManagesLandingCms;

    public function index(): Response
    {
        return Inertia::render('courier/admin/categories/index', [
            'categories' => CourierParcelCategory::query()->with('translations')
                ->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (CourierParcelCategory $c) => $this->payload($c))->values(),
            'languages' => $this->cmsLanguages(),
            'default_locale' => $this->cmsDefaultLocale(),
            'ai_enabled' => $this->cmsAiEnabled(),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new CourierParcelCategory());
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->save($request, CourierParcelCategory::query()->findOrFail($id));
    }

    public function destroy(int $id): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $category = CourierParcelCategory::query()->findOrFail($id);
        // Parcels keep their price history; the FK nulls out their category link.
        $this->deleteImage($category->image);
        $category->delete();

        return response()->json(['successMessage' => 'Category deleted.']);
    }

    private function save(Request $request, CourierParcelCategory $category): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $locales = $this->cmsLocaleCodes();
        $default = $this->cmsDefaultLocale();

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/', Rule::unique('courier_parcel_categories', 'code')->ignore($category->id)],
            'surcharge' => ['required', 'numeric', 'min:0'],
            'default_fragile' => ['boolean'],
            'blocked' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'active' => ['boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
            'remove_image' => ['boolean'],
            'translations' => ['required', 'array'],
            'translations.*.name' => ['nullable', 'string', 'max:80'],
            'translations.*.description' => ['nullable', 'string', 'max:255'],
        ]);

        $translations = collect($data['translations'])
            ->filter(fn ($row, $locale) => in_array(strtolower((string) $locale), $locales, true))
            ->mapWithKeys(fn ($row, $locale) => [strtolower((string) $locale) => [
                'name' => trim((string) ($row['name'] ?? '')),
                'description' => trim((string) ($row['description'] ?? '')) ?: null,
            ]]);

        // The default language is the fallback every other language falls back to, so it must be filled in.
        if (($translations[$default]['name'] ?? '') === '') {
            return response()->json(['alertMessage' => "A name in the default language ({$default}) is required."], 422);
        }

        DB::transaction(function () use ($request, $category, $data, $translations) {
            $category->fill([
                'code' => $data['code'],
                'surcharge' => $data['surcharge'],
                'default_fragile' => (bool) ($data['default_fragile'] ?? false),
                'blocked' => (bool) ($data['blocked'] ?? false),
                'sort_order' => $data['sort_order'] ?? 0,
                'active' => (bool) ($data['active'] ?? true),
            ]);

            if ($request->hasFile('image')) {
                $this->deleteImage($category->image);
                $category->image = $request->file('image')->store('courier/categories', 'public');
            } elseif ($request->boolean('remove_image')) {
                $this->deleteImage($category->image);
                $category->image = null;
            }

            $category->save();

            $keep = [];
            foreach ($translations as $locale => $row) {
                if ($row['name'] === '') {
                    continue; // an empty language falls back to the default one
                }
                $category->translations()->updateOrCreate(['locale' => $locale], $row);
                $keep[] = $locale;
            }
            $category->translations()->whereNotIn('locale', $keep)->delete();
        });

        return response()->json([
            'successMessage' => 'Category saved.',
            'category' => $this->payload($category->fresh('translations')),
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(CourierParcelCategory $c): array
    {
        return [
            'id' => $c->id,
            'code' => $c->code,
            'image_url' => $c->imageUrl(),
            'surcharge' => (float) $c->surcharge,
            'default_fragile' => (bool) $c->default_fragile,
            'blocked' => (bool) $c->blocked,
            'sort_order' => (int) $c->sort_order,
            'active' => (bool) $c->active,
            'translations' => $c->translations->mapWithKeys(fn ($t) => [
                strtolower($t->locale) => ['name' => $t->name, 'description' => $t->description],
            ])->all() ?: (object) [],
        ];
    }

    private function deleteImage(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    private function isDemo(): bool
    {
        return env('APP_FOR') === 'demo';
    }

    private function demoDenied(): JsonResponse
    {
        return response()->json(['alertMessage' => 'You are not Authorized'], 403);
    }
}
