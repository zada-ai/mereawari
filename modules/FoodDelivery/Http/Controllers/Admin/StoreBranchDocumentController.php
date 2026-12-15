<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\ManagesUploadedDocuments;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\StoreDocument;
use Modules\FoodDelivery\Models\StoreNeededDocument;

/**
 * @group Food-Admin-Store-Branch-Documents
 *
 * Admin review and upload of KYC documents for store branches.
 */
class StoreBranchDocumentController extends Controller
{
    use ManagesUploadedDocuments;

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

    /** Inertia page path prefix for branch document screens. */
    protected function documentsPagePrefix(): string
    {
        return 'food-delivery/admin/stores';
    }

    /** Admin URL for the branch documents list page. */
    protected function documentsListRoute(int $entityId): string
    {
        return '/food-delivery/admin/stores/'.$entityId.'/documents';
    }

    /** Admin URL for uploading a specific branch document. */
    protected function documentUploadRoute(int $entityId, int $documentId): string
    {
        return '/food-delivery/admin/stores/'.$entityId.'/documents/upload/'.$documentId;
    }

    /** Admin URL for approving or declining a branch document. */
    protected function documentToggleRoute(int $entityId, int $documentId, int $status): string
    {
        return '/food-delivery/admin/stores/'.$entityId.'/documents/toggle/'.$documentId.'/'.$status;
    }

    /** Load the store branch entity (with user) for document screens. */
    protected function resolveEntity(int $entityId): Model
    {
        return FoodStore::with('user')->findOrFail($entityId);
    }

    /** Fetch all uploaded documents belonging to the store branch. */
    protected function getEntityDocuments(Model $entity): Collection
    {
        return StoreDocument::query()
            ->where('food_store_id', $entity->id)
            ->get();
    }

    /**
     * When all required docs are approved and the owner is approved,
     * optionally auto-approve the branch based on food settings.
     */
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

    /** Use the store branch primary key as the upload entity id. */
    protected function entityKeyValue(Model $entity): int
    {
        return (int) $entity->id;
    }

    /** Hook after approve/decline; no extra branch-specific side effects. */
    protected function afterDocumentToggle(Model $entity, int $status, Request $request): void
    {
        //
    }
}
