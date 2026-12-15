<?php

namespace Modules\Ecommerce\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @group Ecommerce-Admin-Needed-Documents
 *
 * Shared Inertia CRUD for configuring required document types (owner or store).
 * Mirrors FoodDelivery's ManagesNeededDocuments, trimmed to match Ecommerce's
 * simpler needed-document model (no image_type / locale-key fields).
 */
trait ManagesNeededDocuments
{
    abstract protected function neededDocumentModel(): string;

    abstract protected function neededDocumentPagePrefix(): string;

    public function index(): Response
    {
        return Inertia::render($this->neededDocumentPagePrefix().'/index', ['app_for' => env('APP_FOR')]);
    }

    public function list(Request $request): JsonResponse
    {
        $query = $this->neededDocumentModel()::query()->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', '%'.$search.'%');
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json(['results' => $results->items(), 'paginator' => $results]);
    }

    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validateNeededDocument($request);
        $validated['active'] = true;

        /** @var Model $document */
        $document = $this->neededDocumentModel()::create($validated);

        return response()->json(['successMessage' => 'Document created successfully.', 'result' => $document], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        /** @var Model $document */
        $document = $this->neededDocumentModel()::findOrFail($id);
        $document->update($this->validateNeededDocument($request));

        return response()->json(['successMessage' => 'Document updated successfully.', 'result' => $document->fresh()], 201);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate(['id' => 'required|integer', 'status' => 'required|boolean']);

        $this->neededDocumentModel()::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Document status updated successfully.']);
    }

    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $this->neededDocumentModel()::findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Document deleted successfully.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateNeededDocument(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'has_identify_number' => 'required|boolean',
            'has_expiry_date' => 'required|boolean',
            'document_name_front' => 'nullable|string|max:255',
            'document_name_back' => 'nullable|string|max:255',
            'is_editable' => 'nullable|boolean',
            'is_required' => 'nullable|boolean',
        ]);

        $validated['doc_type'] = 'image';
        $validated['has_identify_number'] = filter_var($request->input('has_identify_number'), FILTER_VALIDATE_BOOLEAN);
        $validated['has_expiry_date'] = filter_var($request->input('has_expiry_date'), FILTER_VALIDATE_BOOLEAN);
        $validated['is_editable'] = filter_var($request->input('is_editable', true), FILTER_VALIDATE_BOOLEAN);
        $validated['is_required'] = filter_var($request->input('is_required', true), FILTER_VALIDATE_BOOLEAN);

        return $validated;
    }
}
