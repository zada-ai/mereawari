<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodStorePayoutMethod;
use Modules\FoodDelivery\Models\FoodStorePayoutMethodField;

/**
 * @group Food-Admin-Store-Payout-Methods
 *
 * Admin CRUD for store payout methods and their input field definitions.
 */
class StorePayoutMethodController extends Controller
{
    /**
     * Render the payout methods list page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/admin/payout-methods/index');
    }

    /**
     * Render the create payout method form.
     */
    public function create(): Response
    {
        return Inertia::render('food-delivery/admin/payout-methods/create');
    }

    /**
     * Paginated JSON list of payout methods with their fields.
     */
    public function list(Request $request): JsonResponse
    {
        $query = FoodStorePayoutMethod::query()
            ->with('fields')
            ->orderBy('method_name')
            ->paginate((int) ($request->input('limit') ?: 10));

        $results = collect($query->items())->map(function (FoodStorePayoutMethod $method) {
            return [
                'id' => $method->id,
                'method_name' => $method->method_name,
                'active' => $method->active,
                'field_names' => $method->fields->pluck('input_field_name')->all(),
                'fields' => $method->fields,
            ];
        });

        return response()->json([
            'results' => $results,
            'paginator' => $query,
        ]);
    }

    /**
     * Create a payout method and its required input fields.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'method' => ['required', 'string', Rule::unique('food_store_payout_methods', 'method_name')],
            'fields' => 'required|array|min:1',
            'fields.*.input_field_name' => 'required|string',
            'fields.*.placeholder' => 'nullable|string',
            'fields.*.isRequired' => 'boolean',
            'fields.*.input_field_type' => 'required|string',
        ]);

        $method = FoodStorePayoutMethod::create([
            'method_name' => $this->formatFieldName($validated['method']),
        ]);

        foreach ($validated['fields'] as $fieldData) {
            FoodStorePayoutMethodField::create([
                'food_store_payout_method_id' => $method->id,
                'input_field_name' => $this->formatFieldName($fieldData['input_field_name']),
                'placeholder' => $fieldData['placeholder'] ?? null,
                'is_required' => $fieldData['isRequired'] ?? false,
                'input_field_type' => $fieldData['input_field_type'],
            ]);
        }

        return response()->json(['message' => 'Payout method created successfully.'], 201);
    }

    /**
     * Render the edit payout method form with existing fields.
     */
    public function edit(int $id): Response
    {
        $method = FoodStorePayoutMethod::with('fields')->findOrFail($id);

        return Inertia::render('food-delivery/admin/payout-methods/edit', [
            'method' => $method,
        ]);
    }

    /**
     * Update a payout method name and sync create/update/delete of fields.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $method = FoodStorePayoutMethod::findOrFail($id);

        $validated = $request->validate([
            'method' => ['required', 'string', Rule::unique('food_store_payout_methods', 'method_name')->ignore($method->id)],
            'fields' => 'required|array|min:1',
            'fields.*.id' => 'sometimes|integer|exists:food_store_payout_method_fields,id',
            'fields.*.input_field_name' => 'required|string',
            'fields.*.placeholder' => 'nullable|string',
            'fields.*.is_required' => 'boolean',
            'fields.*.input_field_type' => 'required|string',
            'removedFields' => 'array',
            'removedFields.*' => 'integer|exists:food_store_payout_method_fields,id',
        ]);

        $method->update(['method_name' => $this->formatFieldName($validated['method'])]);

        if (! empty($validated['removedFields'])) {
            FoodStorePayoutMethodField::whereIn('id', $validated['removedFields'])->delete();
        }

        foreach ($validated['fields'] as $fieldData) {
            if (! empty($fieldData['id'])) {
                $field = FoodStorePayoutMethodField::find($fieldData['id']);
                $field?->update([
                    'input_field_name' => $this->formatFieldName($fieldData['input_field_name']),
                    'placeholder' => $fieldData['placeholder'] ?? null,
                    'is_required' => $fieldData['is_required'] ?? false,
                    'input_field_type' => $fieldData['input_field_type'],
                ]);
            } else {
                $method->fields()->create([
                    'input_field_name' => $this->formatFieldName($fieldData['input_field_name']),
                    'placeholder' => $fieldData['placeholder'] ?? null,
                    'is_required' => $fieldData['is_required'] ?? false,
                    'input_field_type' => $fieldData['input_field_type'],
                ]);
            }
        }

        return response()->json(['message' => 'Payout method updated successfully.']);
    }

    /**
     * Delete a payout method.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        FoodStorePayoutMethod::findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Payout method deleted successfully.']);
    }

    /**
     * Toggle active status for a payout method.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_store_payout_methods,id',
            'status' => 'required|boolean',
        ]);

        FoodStorePayoutMethod::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Status updated successfully.']);
    }

    /** Normalize method/field labels to snake_case slugs for storage. */
    private function formatFieldName(string $name): string
    {
        return Str::slug(str_replace(' ', '_', $name), '_');
    }
}
