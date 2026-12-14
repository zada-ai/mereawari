<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Grocery\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\Grocery\Models\GroceryStoreOwner;
use Modules\Grocery\Models\GroceryStoreOwnerDocument;
use Modules\Grocery\Models\GroceryStoreOwnerNeededDocument;

/**
 * @group Grocery-Admin-Store-Owner-Documents
 *
 * Upload and review documents for grocery store owners in the admin panel.
 */
class StoreOwnerDocumentController extends Controller
{
    use ManagesUploadedDocuments;

    /** Query builder for required owner document types. */
    protected function neededDocumentQuery()
    {
        return GroceryStoreOwnerNeededDocument::query();
    }

    /** Eloquent model class for uploaded owner documents. */
    protected function uploadedDocumentModel(): string
    {
        return GroceryStoreOwnerDocument::class;
    }

    /** Foreign key column linking uploads to the owner record. */
    protected function entityForeignKey(): string
    {
        return 'owner_id';
    }

    /** Disk path prefix for owner document file uploads. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/grocery/documents/store-owners/'.$entityId;
    }

    /** Inertia page path prefix for owner document screens. */
    protected function documentsPagePrefix(): string
    {
        return 'grocery-delivery/admin/store-owners';
    }

    /** Resolve the store owner entity for document management. */
    protected function resolveEntity(int $entityId): Model
    {
        return GroceryStoreOwner::with('user')->findOrFail($entityId);
    }

    /** Load uploaded documents for the owner (keyed by owner_id). */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return GroceryStoreOwnerDocument::query()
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
