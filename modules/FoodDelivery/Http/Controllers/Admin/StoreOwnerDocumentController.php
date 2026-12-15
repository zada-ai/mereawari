<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Base\Constants\Masters\DriverDocumentStatus;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\StoreOwnerDocument;
use Modules\FoodDelivery\Models\StoreOwnerNeededDocument;

/**
 * @group Food-Admin-Store-Owner-Documents
 *
 * Upload and review documents for store owners in the admin panel.
 */
class StoreOwnerDocumentController extends Controller
{
    use ManagesUploadedDocuments;

    /** Query builder for required owner document types. */
    protected function neededDocumentQuery()
    {
        return StoreOwnerNeededDocument::query();
    }

    /** Eloquent model class for uploaded owner documents. */
    protected function uploadedDocumentModel(): string
    {
        return StoreOwnerDocument::class;
    }

    /** Foreign key column linking uploads to the owner user. */
    protected function entityForeignKey(): string
    {
        return 'user_id';
    }

    /** Disk path prefix for owner document file uploads. */
    protected function documentUploadPath(int $entityId): string
    {
        return 'uploads/food/documents/store-owners/'.$entityId;
    }

    /** Inertia page path prefix for owner document screens. */
    protected function documentsPagePrefix(): string
    {
        return 'food-delivery/admin/store-owners';
    }

    /** Frontend list route for an owner's documents. */
    protected function documentsListRoute(int $entityId): string
    {
        return '/food-delivery/admin/store-owners/'.$entityId.'/documents';
    }

    /** Frontend upload route for a specific owner document. */
    protected function documentUploadRoute(int $entityId, int $documentId): string
    {
        return '/food-delivery/admin/store-owners/'.$entityId.'/documents/upload/'.$documentId;
    }

    /** Frontend approve/decline toggle route for an owner document. */
    protected function documentToggleRoute(int $entityId, int $documentId, int $status): string
    {
        return '/food-delivery/admin/store-owners/'.$entityId.'/documents/toggle/'.$documentId.'/'.$status;
    }

    /** Resolve the store owner entity for document management. */
    protected function resolveEntity(int $entityId): Model
    {
        return FoodStoreOwner::with('user')->findOrFail($entityId);
    }

    /** Load uploaded documents for the owner (keyed by user_id). */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return StoreOwnerDocument::query()
            ->where('user_id', $entity->user_id)
            ->get();
    }

    /** Auto-approve or mark documents submitted when all required docs are approved. */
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

    /** Value stored on uploads for this entity (owner user id). */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->user_id;
    }

    /** On decline/reupload, clear user approval and store the rejection reason. */
    protected function afterDocumentToggle(Model $entity, int $status, Request $request): void
    {
        if ($status !== DriverDocumentStatus::REUPLOADED_AND_DECLINED) {
            return;
        }

        $entity->user?->update([
            'approve' => 0,
            'reason' => $request->input('reason'),
        ]);
    }
}
