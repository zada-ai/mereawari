<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\StoreDocument;
use Modules\FoodDelivery\Models\StoreNeededDocument;

/**
 * @group Food-Store-Branch-Documents
 *
 * Store portal upload and listing of KYC documents for the active branch.
 */
class BranchDocumentController extends Controller
{
    use ManagesUploadedDocuments;
    use ResolvesStorePortal;

    /** Query of required document types for store branches. */
    protected function neededDocumentQuery()
    {
        return StoreNeededDocument::query();
    }

    /** Eloquent model class used for uploaded branch documents. */
    protected function uploadedDocumentModel(): string
    {
        return StoreDocument::class;
    }

    /** Foreign key column linking uploads to the store branch. */
    protected function entityForeignKey(): string
    {
        return 'food_store_id';
    }

    /** Local disk path prefix for storing branch document files. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/food/documents/stores/'.$entityId;
    }

    /** Inertia page path prefix for store portal branch document screens. */
    protected function documentsPagePrefix(): string
    {
        return 'food-delivery/store/branch-documents';
    }

    /** Store portal URL for the branch documents list page. */
    protected function documentsListRoute(int $entityId): string
    {
        return '/food-delivery/store/documents/branch';
    }

    /** Store portal URL for uploading a specific branch document. */
    protected function documentUploadRoute(int $entityId, int $documentId): string
    {
        return '/food-delivery/store/documents/branch/upload/'.$documentId;
    }

    /** Store portal URL for approving or declining a branch document. */
    protected function documentToggleRoute(int $entityId, int $documentId, int $status): string
    {
        return '/food-delivery/store/documents/branch/toggle/'.$documentId.'/'.$status;
    }

    /** Load the owned store branch entity (with user) for document screens. */
    protected function resolveEntity(int $entityId): Model
    {
        return $this->portal()->ownedStore($entityId)->load('user');
    }

    /** Fetch all uploaded documents belonging to the store branch. */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return StoreDocument::query()
            ->where('food_store_id', $entity->id)
            ->get();
    }

    /** After required docs are approved, sync branch approve/status from settings. */
    protected function syncEntityApproval(Model $entity): void
    {
        if (! $this->allRequiredDocumentsApproved($entity)) {
            return;
        }

        $owner = FoodStoreOwner::query()->where('user_id', $entity->user_id)->first();
        if (! $owner?->approve) {
            return;
        }

        $autoApprove = (int) get_settings('food_auto_approve_store_branch') === 1;

        $entity->update([
            'approve' => $autoApprove,
            'active' => $autoApprove,
            'status' => $autoApprove ? 'approved' : 'documents_submitted',
        ]);
    }

    /** Primary key value used on uploaded document rows for this entity. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->id;
    }

    /** No-op after document toggle in the store portal flow. */
    protected function afterDocumentToggle(Model $entity, int $status, Request $request): void
    {
        //
    }

    /**
     * Render the branch documents list page for the active store.
     */
    public function index()
    {
        $this->requireBranchDocumentsAccess();

        $store = $this->ownedStore();
        $entity = $this->resolveEntity($store->id);

        return \Inertia\Inertia::render('food-delivery/store/branch-documents/index', array_merge($this->portalPageProps(), [
            'entityId' => $store->id,
            'entity' => $entity,
            'documents' => $this->buildDocumentList($entity),
        ]));
    }

    /**
     * Render the upload form for a branch needed-document type.
     */
    public function uploadPage(int $documentId)
    {
        $store = $this->ownedStore();
        $entity = $this->resolveEntity($store->id);
        $document = $this->neededDocumentQuery()->findOrFail($documentId);
        $uploaded = $this->uploadedDocumentModel()::query()
            ->where($this->entityForeignKey(), $this->entityKeyValue($entity))
            ->where('document_id', $documentId)
            ->first();

        if ($uploaded) {
            $uploaded->image = $uploaded->image_url;
            $uploaded->back_image = $uploaded->back_image_url;
        }

        return \Inertia\Inertia::render('food-delivery/store/branch-documents/document-upload', array_merge($this->portalPageProps(), [
            'entityId' => $store->id,
            'entity' => $entity,
            'document' => $document,
            'uploaded' => $uploaded,
        ]));
    }

    /**
     * Store or replace an uploaded branch document for the active store.
     */
    public function uploadStore(Request $request, int $documentId)
    {
        $store = $this->ownedStore();

        return $this->documentUploadStore($request, $store->id, $documentId);
    }
}
