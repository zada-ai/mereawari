<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Ecommerce\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceStoreOwnerDocument;
use Modules\Ecommerce\Models\EcommerceStoreOwnerNeededDocument;

/**
 * @group Ecommerce-Admin-Store-Owner-Documents
 *
 * Upload and review documents for ecommerce store owners in the admin panel.
 */
class StoreOwnerDocumentController extends Controller
{
    use ManagesUploadedDocuments;

    /** Query builder for required owner document types. */
    protected function neededDocumentQuery()
    {
        return EcommerceStoreOwnerNeededDocument::query();
    }

    /** Eloquent model class for uploaded owner documents. */
    protected function uploadedDocumentModel(): string
    {
        return EcommerceStoreOwnerDocument::class;
    }

    /** Foreign key column linking uploads to the owner record. */
    protected function entityForeignKey(): string
    {
        return 'owner_id';
    }

    /** Disk path prefix for owner document file uploads. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/ecommerce/documents/store-owners/'.$entityId;
    }

    /** Inertia page path prefix for owner document screens. */
    protected function documentsPagePrefix(): string
    {
        return 'ecommerce/admin/store-owners';
    }

    /** Resolve the store owner entity for document management. */
    protected function resolveEntity(int $entityId): Model
    {
        return EcommerceStoreOwner::with('user')->findOrFail($entityId);
    }

    /** Load uploaded documents for the owner (keyed by owner_id). */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return EcommerceStoreOwnerDocument::query()
            ->where('owner_id', $entity->id)
            ->get();
    }

    /** Use the store owner's own primary key as the upload entity id. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->id;
    }

    /**
     * v1 keeps owner approval a direct admin action (see StoreOwnerController),
     * so document approval does not auto-flip the owner's approve/status flags.
     */
    protected function syncEntityApproval(Model $entity): void
    {
        //
    }
}
