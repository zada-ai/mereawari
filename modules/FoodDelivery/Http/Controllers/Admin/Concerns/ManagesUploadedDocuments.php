<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin\Concerns;

use App\Base\Constants\Masters\DriverDocumentStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @group Food-Admin-Uploaded-Documents
 *
 * Shared Inertia flows for listing, uploading, and approving entity KYC documents.
 */
trait ManagesUploadedDocuments
{
    /** Query builder for active needed-document type definitions. */
    abstract protected function neededDocumentQuery();

    /** Eloquent model class for uploaded document rows. */
    abstract protected function uploadedDocumentModel(): string;

    /** Foreign key column on the uploaded document table (e.g. user_id, food_store_id). */
    abstract protected function entityForeignKey(): string;

    /** Local disk directory for storing this entity's document files. */
    abstract protected function documentUploadPath(int $entityId): string;

    /** Inertia page path prefix for documents / document-upload screens. */
    abstract protected function documentsPagePrefix(): string;

    /** Admin URL to the entity's documents list. */
    abstract protected function documentsListRoute(int $entityId): string;

    /** Admin URL to upload a specific document for the entity. */
    abstract protected function documentUploadRoute(int $entityId, int $documentId): string;

    /** Admin URL to approve/decline a document for the entity. */
    abstract protected function documentToggleRoute(int $entityId, int $documentId, int $status): string;

    /** Resolve the owner or store entity used on document screens. */
    abstract protected function resolveEntity(int $entityId): Model;

    /** Collection of uploaded documents for the given entity. */
    abstract protected function getEntityDocuments(Model $entity): Collection;

    /** After all required docs are approved, sync entity approve/status flags. */
    abstract protected function syncEntityApproval(Model $entity): void;

    /**
     * Render the entity documents list page with upload status per type.
     */
    public function documents(int $entityId): Response
    {
        $entity = $this->resolveEntity($entityId);

        return Inertia::render($this->documentsPagePrefix().'/documents', [
            'entityId' => $entityId,
            'entity' => $entity,
            'documents' => $this->buildDocumentList($entity),
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the upload form for a single needed document type.
     */
    public function documentUpload(int $entityId, int $documentId): Response
    {
        $entity = $this->resolveEntity($entityId);
        $document = $this->neededDocumentQuery()->findOrFail($documentId);
        $uploaded = $this->uploadedDocumentModel()::query()
            ->where($this->entityForeignKey(), $this->entityKeyValue($entity))
            ->where('document_id', $documentId)
            ->first();

        if ($uploaded) {
            $uploaded->image = $uploaded->image_url;
            $uploaded->back_image = $uploaded->back_image_url;
        }

        return Inertia::render($this->documentsPagePrefix().'/document-upload', [
            'entityId' => $entityId,
            'entity' => $entity,
            'document' => $document,
            'uploaded' => $uploaded,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Store or replace an uploaded document image (and optional back image).
     */
    public function documentUploadStore(Request $request, int $entityId, int $documentId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $entity = $this->resolveEntity($entityId);
        $document = $this->neededDocumentQuery()->findOrFail($documentId);

        $entityKey = $this->entityForeignKey();
        $entityValue = $this->entityKeyValue($entity);
        $uploadPath = $this->documentUploadPath($entityValue);

        $existing = $this->uploadedDocumentModel()::query()
            ->where($entityKey, $entityValue)
            ->where('document_id', $documentId)
            ->first();

        $backImageRules = 'nullable|image|max:4096';
        if ($document->image_type === 'front_and_back' && ! $existing?->back_image && ! $request->hasFile('back_image')) {
            $backImageRules = 'required|image|max:4096';
        }

        $rules = [
            'identify_number' => $document->has_identify_number ? 'required|string|max:255' : 'nullable|string|max:255',
            'expiry_date' => $document->has_expiry_date ? 'required|date' : 'nullable|date',
            'image' => 'required|image|max:4096',
            'back_image' => $backImageRules,
        ];

        $validated = $request->validate($rules);

        $payload = [
            $entityKey => $entityValue,
            'document_id' => $documentId,
            'identify_number' => $validated['identify_number'] ?? null,
            'expiry_date' => ! empty($validated['expiry_date'])
                ? Carbon::parse($validated['expiry_date'])->toDateTimeString()
                : null,
            'image' => $this->storeDocumentFile($request->file('image'), $uploadPath),
        ];

        if ($request->hasFile('back_image')) {
            $payload['back_image'] = $this->storeDocumentFile($request->file('back_image'), $uploadPath);
        } elseif ($existing?->back_image) {
            $payload['back_image'] = $existing->getRawOriginal('back_image');
        }

        if ($existing) {
            $this->deleteDocumentFile($uploadPath, $existing->getRawOriginal('image'));
            if ($existing->getRawOriginal('back_image') && $request->hasFile('back_image')) {
                $this->deleteDocumentFile($uploadPath, $existing->getRawOriginal('back_image'));
            }

            $payload['document_status'] = DriverDocumentStatus::REUPLOADED_AND_WAITING_FOR_APPROVAL;
            $existing->update($payload);
        } else {
            $payload['document_status'] = DriverDocumentStatus::UPLOADED_AND_WAITING_FOR_APPROVAL;
            $this->uploadedDocumentModel()::create($payload);
        }

        $this->markEntityDocumentsSubmitted($entity);

        return response()->json([
            'successMessage' => 'Document uploaded successfully.',
        ], 201);
    }

    /**
     * Approve or decline an uploaded document and sync entity approval when needed.
     */
    public function documentToggle(Request $request, int $entityId, int $documentId, int $status): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $entity = $this->resolveEntity($entityId);
        $entityKey = $this->entityForeignKey();

        $uploaded = $this->uploadedDocumentModel()::query()
            ->where($entityKey, $this->entityKeyValue($entity))
            ->where('document_id', $documentId)
            ->firstOrFail();

        $uploaded->update([
            'document_status' => $status,
            'comment' => $request->input('reason'),
        ]);

        if ($status === DriverDocumentStatus::UPLOADED_AND_APPROVED) {
            $this->syncEntityApproval($entity->fresh());
        }

        if ($status === DriverDocumentStatus::REUPLOADED_AND_DECLINED) {
            $entity->update(['approve' => false, 'status' => 'declined']);
        }

        $this->afterDocumentToggle($entity->fresh(), $status, $request);

        $allRequiredApproved = $this->allRequiredDocumentsApproved($entity->fresh());

        return response()->json([
            'successMessage' => $status === DriverDocumentStatus::UPLOADED_AND_APPROVED
                ? 'Document approved successfully.'
                : 'Document declined successfully.',
            'allDocumentsApproved' => $allRequiredApproved,
        ]);
    }

    /** Merge needed-document types with uploaded rows for the list UI. */
    protected function buildDocumentList(Model $entity): array
    {
        $uploaded = $this->getEntityDocuments($entity)->keyBy('document_id');

        return $this->neededDocumentQuery()
            ->where('active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($doc) use ($uploaded) {
                $row = $uploaded->get($doc->id);

                return [
                    'id' => $doc->id,
                    'name' => $doc->name,
                    'doc_type' => $doc->doc_type,
                    'image_type' => $doc->image_type,
                    'has_identify_number' => $doc->has_identify_number,
                    'has_expiry_date' => $doc->has_expiry_date,
                    'is_required' => $doc->is_required,
                    'document_name_front' => $doc->document_name_front,
                    'document_name_back' => $doc->document_name_back,
                    'uploaded' => (bool) $row,
                    'identify_number' => $row?->identify_number,
                    'expiry_date' => $row?->expiry_date?->format('Y-m-d'),
                    'document_status' => $row?->document_status,
                    'comment' => $row?->comment,
                    'image' => $row?->image_url,
                    'back_image' => $row?->back_image_url,
                ];
            })
            ->values()
            ->all();
    }

    /** True when every active required document type is approved for the entity. */
    protected function allRequiredDocumentsApproved(Model $entity): bool
    {
        $requiredIds = $this->neededDocumentQuery()
            ->where('active', true)
            ->where('is_required', true)
            ->pluck('id');

        if ($requiredIds->isEmpty()) {
            return true;
        }

        $approvedCount = $this->uploadedDocumentModel()::query()
            ->where($this->entityForeignKey(), $this->entityKeyValue($entity))
            ->whereIn('document_id', $requiredIds)
            ->where('document_status', DriverDocumentStatus::UPLOADED_AND_APPROVED)
            ->count();

        return $approvedCount === $requiredIds->count();
    }

    /** Move entity from pending to documents_submitted after first upload. */
    protected function markEntityDocumentsSubmitted(Model $entity): void
    {
        if ($entity->status === 'pending') {
            $entity->update(['status' => 'documents_submitted']);
        }
    }

    /** Persist an uploaded image under the entity path; returns stored filename. */
    protected function storeDocumentFile($file, string $uploadPath): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs($uploadPath, $filename, 'local');

        return $filename;
    }

    /** Delete a previously stored document file from the local disk. */
    protected function deleteDocumentFile(string $uploadPath, ?string $filename): void
    {
        if ($filename) {
            Storage::disk('local')->delete($uploadPath.'/'.$filename);
        }
    }

    /** Default entity key: value of the foreign-key attribute on the entity. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->{$this->entityForeignKey()};
    }

    /** Optional hook after approve/decline for entity-specific side effects. */
    protected function afterDocumentToggle(Model $entity, int $status, Request $request): void
    {
        //
    }
}
