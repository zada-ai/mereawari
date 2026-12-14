<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Ecommerce\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreDocument;
use Modules\Ecommerce\Models\EcommerceStoreNeededDocument;

/**
 * @group Ecommerce-Admin-Store-Branch-Documents
 *
 * Admin review and upload of KYC documents for ecommerce store branches.
 */
class StoreBranchDocumentController extends Controller
{
    use ManagesUploadedDocuments;

    /** Query of required document types for store branches. */
    protected function neededDocumentQuery()
    {
        return EcommerceStoreNeededDocument::query();
    }

    /** Eloquent model class used for uploaded branch documents. */
    protected function uploadedDocumentModel(): string
    {
        return EcommerceStoreDocument::class;
    }

    /** Foreign key column linking uploads to the store branch. */
    protected function entityForeignKey(): string
    {
        return 'store_id';
    }

    /** Local disk path prefix for storing branch document files. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/ecommerce/documents/stores/'.$entityId;
    }

    /** Inertia page path prefix for branch document screens. */
    protected function documentsPagePrefix(): string
    {
        return 'ecommerce/admin/stores';
    }

    /** Load the store branch entity (with user) for document screens. */
    protected function resolveEntity(int $entityId): Model
    {
        return EcommerceStore::with('user')->findOrFail($entityId);
    }

    /** Fetch all uploaded documents belonging to the store branch. */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return EcommerceStoreDocument::query()
            ->where('store_id', $entity->id)
            ->get();
    }

    /** Use the store branch's own primary key as the upload entity id. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->id;
    }

    /**
     * v1 keeps branch approval a direct admin action (see StoreController),
     * so document approval does not auto-flip the branch's approve/status flags.
     */
    protected function syncEntityApproval(Model $entity): void
    {
        //
    }
}
