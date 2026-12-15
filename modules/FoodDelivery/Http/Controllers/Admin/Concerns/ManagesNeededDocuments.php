<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @group Food-Admin-Needed-Documents
 *
 * Shared Inertia CRUD for configuring required document types (owner or store).
 */
trait ManagesNeededDocuments
{
    /** Eloquent model class for the needed-document definition table. */
    abstract protected function neededDocumentModel(): string;

    /** Inertia page path prefix (index/create) for this document type. */
    abstract protected function neededDocumentPagePrefix(): string;

    /**
     * Render the needed-documents list page.
     */
    public function index(): Response
    {
        return Inertia::render($this->neededDocumentPagePrefix().'/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create needed-document form.
     */
    public function create(): Response
    {
        return Inertia::render($this->neededDocumentPagePrefix().'/create');
    }

    /**
     * Render the edit form (reuses the create page with existing document).
     */
    public function edit(int $id): Response
    {
        $document = $this->neededDocumentModel()::findOrFail($id);

        return Inertia::render($this->neededDocumentPagePrefix().'/create', [
            'document' => $document,
        ]);
    }

    /**
     * Paginated JSON list of needed documents, optionally filtered by name.
     */
    public function list(Request $request): JsonResponse
    {
        $query = $this->neededDocumentModel()::query()->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', '%'.$search.'%');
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
     * Create a new required document type definition.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validateNeededDocument($request);
        $validated['active'] = true;

        /** @var Model $document */
        $document = $this->neededDocumentModel()::create($validated);

        return response()->json([
            'successMessage' => 'Document created successfully.',
            'result' => $document,
        ], 201);
    }

    /**
     * Update an existing needed document type definition.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        /** @var Model $document */
        $document = $this->neededDocumentModel()::findOrFail($id);
        $document->update($this->validateNeededDocument($request));

        return response()->json([
            'successMessage' => 'Document updated successfully.',
            'result' => $document->fresh(),
        ], 201);
    }

    /**
     * Toggle active status for a needed document type.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer',
            'status' => 'required|boolean',
        ]);

        $this->neededDocumentModel()::where('id', $validated['id'])
            ->update(['active' => $validated['status']]);

        return response()->json([
            'successMessage' => 'Document status updated successfully.',
        ]);
    }

    /**
     * Delete a needed document type definition.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $this->neededDocumentModel()::findOrFail($id)->delete();

        return response()->json([
            'successMessage' => 'Document deleted successfully.',
        ]);
    }

    /**
     * Validate and normalize needed-document form input (booleans, identify number).
     *
     * @return array<string, mixed>
     */
    private function validateNeededDocument(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'has_identify_number' => 'required|boolean',
            'has_expiry_date' => 'required|boolean',
            'image_type' => 'required|string|in:front,front_and_back',
            'document_name_front' => 'nullable|string|max:255',
            'document_name_back' => 'nullable|string|max:255',
            'identify_number_locale_key' => 'nullable|string|max:255',
            'is_editable' => 'nullable|boolean',
            'is_required' => 'nullable|boolean',
        ]);

        $validated['doc_type'] = 'image';
        $validated['has_identify_number'] = filter_var($request->input('has_identify_number'), FILTER_VALIDATE_BOOLEAN);
        $validated['has_expiry_date'] = filter_var($request->input('has_expiry_date'), FILTER_VALIDATE_BOOLEAN);
        $validated['is_editable'] = filter_var($request->input('is_editable', true), FILTER_VALIDATE_BOOLEAN);
        $validated['is_required'] = filter_var($request->input('is_required', true), FILTER_VALIDATE_BOOLEAN);

        if (! $validated['has_identify_number']) {
            $validated['identify_number_locale_key'] = null;
        }

        return $validated;
    }
}
