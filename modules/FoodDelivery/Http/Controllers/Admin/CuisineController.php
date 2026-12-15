<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\Cuisine;

/**
 * @group Food-Admin-Cuisines
 *
 * CRUD and status management for food delivery cuisines (with translations).
 */
class CuisineController extends Controller
{
    /**
     * Render the cuisines list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/admin/cuisines/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create cuisine Inertia form page.
     */
    public function create(): Response
    {
        return Inertia::render('food-delivery/admin/cuisines/create');
    }

    /**
     * Render the edit cuisine Inertia form page with locale name fields.
     */
    public function edit(int $id): Response
    {
        $cuisine = Cuisine::with('translations')->findOrFail($id);
        $languageFields = [];

        foreach ($cuisine->translations as $translation) {
            $languageFields[$translation->locale] = $translation->name;
        }

        $cuisine->languageFields = $languageFields;

        return Inertia::render('food-delivery/admin/cuisines/create', [
            'cuisine' => $cuisine,
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of cuisines for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $query = Cuisine::query()->orderBy('sort_order')->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', '%'.$search.'%');
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Create a new cuisine with translations and optional image.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'languageFields' => 'required|array',
            'languageFields.en' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|max:2048',
        ]);

        $cuisine = Cuisine::create([
            'name' => $validated['languageFields']['en'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => true,
        ]);

        if ($request->hasFile('image')) {
            $cuisine->image = $this->storeImage($request->file('image'));
            $cuisine->save();
        }

        $this->syncTranslations($cuisine, $validated['languageFields']);

        return response()->json([
            'successMessage' => 'Cuisine created successfully.',
            'cuisine' => $cuisine->fresh('translations'),
        ], 201);
    }

    /**
     * Update an existing cuisine, translations, and image.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $cuisine = Cuisine::findOrFail($id);

        $validated = $request->validate([
            'languageFields' => 'required|array',
            // 'languageFields.en' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|max:2048',
            'remove_image' => 'nullable|boolean',
        ]);

        $cuisine->name = $validated['languageFields']['en'];
        $cuisine->sort_order = $validated['sort_order'] ?? $cuisine->sort_order;

        if ($request->boolean('remove_image') && $cuisine->image) {
            $this->deleteImage($cuisine->image);
            $cuisine->image = null;
        }

        if ($request->hasFile('image')) {
            if ($cuisine->image) {
                $this->deleteImage($cuisine->image);
            }
            $cuisine->image = $this->storeImage($request->file('image'));
        }

        $cuisine->save();
        $this->syncTranslations($cuisine, $validated['languageFields']);

        return response()->json([
            'successMessage' => 'Cuisine updated successfully.',
            'cuisine' => $cuisine->fresh('translations'),
        ], 201);
    }

    /**
     * Delete a cuisine and its stored image file.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $cuisine = Cuisine::findOrFail($id);

        if ($cuisine->image) {
            $this->deleteImage($cuisine->image);
        }

        $cuisine->delete();

        return response()->json([
            'successMessage' => 'Cuisine deleted successfully.',
        ]);
    }

    /**
     * Toggle active status for a cuisine.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_cuisines,id',
            'status' => 'required|boolean',
        ]);

        Cuisine::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json([
            'successMessage' => 'Cuisine status updated successfully.',
        ]);
    }

    /**
     * Replace cuisine locale translations and refresh translation_dataset JSON.
     */
    private function syncTranslations(Cuisine $cuisine, array $languageFields): void
    {
        $cuisine->translations()->delete();

        $translationData = [];
        $translationsDataset = [];

        foreach ($languageFields as $locale => $name) {
            if (! is_string($name) || trim($name) === '') {
                continue;
            }

            $translationData[] = [
                'food_cuisine_id' => $cuisine->id,
                'name' => $name,
                'locale' => $locale,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $translationsDataset[$locale] = [
                'locale' => $locale,
                'name' => $name,
            ];
        }

        if ($translationData !== []) {
            $cuisine->translations()->insert($translationData);
        }

        $cuisine->translation_dataset = json_encode($translationsDataset);
        $cuisine->save();
    }

    /**
     * Store an uploaded cuisine image and return its filename.
     */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/food/cuisines', $filename, 'local');

        return $filename;
    }

    /**
     * Delete a cuisine image file from local storage.
     */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/food/cuisines/'.$filename);
    }
}
