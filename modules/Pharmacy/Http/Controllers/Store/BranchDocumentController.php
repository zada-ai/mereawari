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
use Modules\Pharmacy\Models\PharmacyStoreDocument;
use Modules\Pharmacy\Models\PharmacyStoreNeededDocument;

/**
 * @group Pharmacy-Store-Branch-Documents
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
        return PharmacyStoreNeededDocument::query();
    }

    /** Eloquent model class used for uploaded branch documents. */
    protected function uploadedDocumentModel(): string
    {
        return PharmacyStoreDocument::class;
    }

    /** Foreign key column linking uploads to the store branch. */
    protected function entityForeignKey(): string
    {
        return 'store_id';
    }

    /** Local disk path prefix for storing branch document files. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/pharmacy/documents/stores/'.$entityId;
    }

    /** Inertia page path prefix (unused — index/uploadPage below render store-portal pages directly). */
    protected function documentsPagePrefix(): string
    {
        return 'pharmacy-delivery/store/branch-documents';
    }

    /** Load the active branch entity for document screens (must be owned). */
    protected function resolveEntity(int $entityId): Model
    {
        return $this->ownedStore($entityId);
    }

    /** Fetch all uploaded documents belonging to the store branch. */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return PharmacyStoreDocument::query()
            ->where('store_id', $entity->id)
            ->get();
    }

    /** Use the store branch's own primary key as the upload entity id. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->id;
    }

    /**
     * v1 keeps branch approval a direct admin action, matching the admin
     * document controller's own policy.
     */
    protected function syncEntityApproval(Model $entity): void
    {
        //
    }

    /**
     * Render the branch documents list page for the active branch.
     */
    public function index(): Response
    {
        $this->requireBranchDocumentsAccess();

        $store = $this->ownedStore();
        $entity = $this->resolveEntity($store->id);

        return Inertia::render('pharmacy-delivery/store/branch-documents/index', array_merge($this->portalPageProps(), [
            'entityId' => $store->id,
            'entity' => $entity,
            'documents' => $this->buildDocumentList($entity),
        ]));
    }

    /**
     * Render the upload form for a branch needed-document type.
     */
    public function uploadPage(int $documentId): Response
    {
        $this->requireBranchDocumentsAccess();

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

        return Inertia::render('pharmacy-delivery/store/branch-documents/document-upload', array_merge($this->portalPageProps(), [
            'entityId' => $store->id,
            'entity' => $entity,
            'document' => $document,
            'uploaded' => $uploaded,
        ]));
    }

    /**
     * Store or replace an uploaded branch document.
     */
    public function uploadStore(Request $request, int $documentId)
    {
        $this->requireBranchDocumentsAccess();

        $store = $this->ownedStore();

        return $this->documentUploadStore($request, $store->id, $documentId);
    }
}
