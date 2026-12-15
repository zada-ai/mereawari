<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\StoreOwnerDocument;
use Modules\FoodDelivery\Models\StoreOwnerNeededDocument;

/**
 * @group Food-Store-Owner-Documents
 *
 * Store portal upload and listing of KYC documents for the store owner.
 */
class OwnerDocumentController extends Controller
{
    use ManagesUploadedDocuments;
    use ResolvesStorePortal;

    /** Query of required document types for store owners. */
    protected function neededDocumentQuery()
    {
        return StoreOwnerNeededDocument::query();
    }

    /** Eloquent model class used for uploaded owner documents. */
    protected function uploadedDocumentModel(): string
    {
        return StoreOwnerDocument::class;
    }

    /** Foreign key column linking uploads to the owner user. */
    protected function entityForeignKey(): string
    {
        return 'user_id';
    }

    /** Local disk path prefix for storing owner document files. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/food/documents/store-owners/'.$entityId;
    }

    /** Inertia page path prefix for store portal owner document screens. */
    protected function documentsPagePrefix(): string
    {
        return 'food-delivery/store/owner-documents';
    }

    /** Store portal URL for the owner documents list page. */
    protected function documentsListRoute(int $entityId): string
    {
        return '/food-delivery/store/documents/owner';
    }

    /** Store portal URL for uploading a specific owner document. */
    protected function documentUploadRoute(int $entityId, int $documentId): string
    {
        return '/food-delivery/store/documents/owner/upload/'.$documentId;
    }

    /** Store portal URL for approving or declining an owner document. */
    protected function documentToggleRoute(int $entityId, int $documentId, int $status): string
    {
        return '/food-delivery/store/documents/owner/toggle/'.$documentId.'/'.$status;
    }

    /** Load the current store owner entity (with user) for document screens. */
    protected function resolveEntity(int $entityId): Model
    {
        $owner = $this->portal()->owner();

        if ($owner->id !== $entityId) {
            abort(403);
        }

        return $owner->load('user');
    }

    /** Fetch all uploaded documents belonging to the store owner. */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return StoreOwnerDocument::query()
            ->where('user_id', $entity->user_id)
            ->get();
    }

    /** After required docs are approved, sync owner approve/status from settings. */
    protected function syncEntityApproval(Model $entity): void
    {
        if (! $this->allRequiredDocumentsApproved($entity)) {
            return;
        }

        $autoApprove = (int) get_settings('food_auto_approve_store_owner') === 1;

        $entity->update([
            'approve' => $autoApprove,
            'status' => $autoApprove ? 'approved' : 'documents_submitted',
        ]);

        if ($autoApprove && $entity->user) {
            $entity->user->update(['approve' => 1]);
        }
    }

    /** Primary key value used on uploaded document rows for this entity. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->user_id;
    }

    /** No-op after document toggle in the store portal flow. */
    protected function afterDocumentToggle(Model $entity, int $status, Request $request): void
    {
        //
    }

    /**
     * Render the owner documents list page.
     */
    public function index()
    {
        $this->requireOwnerDocumentsAccess();

        $owner = $this->portal()->owner();
        $entity = $this->resolveEntity($owner->id);

        return \Inertia\Inertia::render('food-delivery/store/owner-documents/index', array_merge($this->portalPageProps(), [
            'entityId' => $owner->id,
            'entity' => $entity,
            'documents' => $this->buildDocumentList($entity),
        ]));
    }

    /**
     * Render the upload form for an owner needed-document type.
     */
    public function uploadPage(int $documentId)
    {
        $owner = $this->portal()->owner();
        $entity = $this->resolveEntity($owner->id);
        $document = $this->neededDocumentQuery()->findOrFail($documentId);
        $uploaded = $this->uploadedDocumentModel()::query()
            ->where($this->entityForeignKey(), $this->entityKeyValue($entity))
            ->where('document_id', $documentId)
            ->first();

        if ($uploaded) {
            $uploaded->image = $uploaded->image_url;
            $uploaded->back_image = $uploaded->back_image_url;
        }

        return \Inertia\Inertia::render('food-delivery/store/owner-documents/document-upload', array_merge($this->portalPageProps(), [
            'entityId' => $owner->id,
            'entity' => $entity,
            'document' => $document,
            'uploaded' => $uploaded,
        ]));
    }

    /**
     * Store or replace an uploaded owner document.
     */
    public function uploadStore(Request $request, int $documentId)
    {
        $owner = $this->portal()->owner();

        return $this->documentUploadStore($request, $owner->id, $documentId);
    }
}
