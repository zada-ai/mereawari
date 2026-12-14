<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreOwnerDocument;
use Modules\Pharmacy\Models\PharmacyStoreOwnerNeededDocument;

/**
 * @group Pharmacy-Store-Owner-Documents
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
        return PharmacyStoreOwnerNeededDocument::query();
    }

    /** Eloquent model class used for uploaded owner documents. */
    protected function uploadedDocumentModel(): string
    {
        return PharmacyStoreOwnerDocument::class;
    }

    /** Foreign key column linking uploads to the owner record. */
    protected function entityForeignKey(): string
    {
        return 'owner_id';
    }

    /** Local disk path prefix for storing owner document files. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/pharmacy/documents/store-owners/'.$entityId;
    }

    /** Inertia page path prefix (unused — index/uploadPage below render store-portal pages directly). */
    protected function documentsPagePrefix(): string
    {
        return 'pharmacy-delivery/store/owner-documents';
    }

    /** Load the current store owner entity for document screens. */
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
        return PharmacyStoreOwnerDocument::query()
            ->where('owner_id', $entity->id)
            ->get();
    }

    /** Use the store owner's own primary key as the upload entity id. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->id;
    }

    /**
     * v1 keeps owner approval a direct admin action, matching the admin
     * document controller's own policy — document approval itself is also
     * admin-only in the store portal (see requireOwnerDocumentsAccess()).
     */
    protected function syncEntityApproval(Model $entity): void
    {
        //
    }

    /**
     * Render the owner documents list page.
     */
    public function index(): Response
    {
        $this->requireOwnerDocumentsAccess();

        $owner = $this->portal()->owner();
        $entity = $this->resolveEntity($owner->id);

        return Inertia::render('pharmacy-delivery/store/owner-documents/index', array_merge($this->portalPageProps(), [
            'entityId' => $owner->id,
            'entity' => $entity,
            'documents' => $this->buildDocumentList($entity),
        ]));
    }

    /**
     * Render the upload form for an owner needed-document type.
     */
    public function uploadPage(int $documentId): Response
    {
        $this->requireOwnerDocumentsAccess();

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

        return Inertia::render('pharmacy-delivery/store/owner-documents/document-upload', array_merge($this->portalPageProps(), [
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
        $this->requireOwnerDocumentsAccess();

        $owner = $this->portal()->owner();

        return $this->documentUploadStore($request, $owner->id, $documentId);
    }
}
