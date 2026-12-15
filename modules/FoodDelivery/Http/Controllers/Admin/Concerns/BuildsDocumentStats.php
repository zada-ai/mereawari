<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin\Concerns;

use App\Base\Constants\Masters\DriverDocumentStatus;
use Illuminate\Database\Eloquent\Model;
use Modules\FoodDelivery\Models\StoreDocument;
use Modules\FoodDelivery\Models\StoreNeededDocument;
use Modules\FoodDelivery\Models\StoreOwnerDocument;
use Modules\FoodDelivery\Models\StoreOwnerNeededDocument;

/**
 * @group Food-Admin-Document-Stats
 *
 * Shared helpers to compute required/uploaded/approved document counts for owners and stores.
 */
trait BuildsDocumentStats
{
    /**
     * Required / uploaded / approved counts for a store owner's KYC documents.
     *
     * @return array{required: int, uploaded: int, approved: int}
     */
    protected function ownerDocumentStats(int $userId): array
    {
        $requiredIds = StoreOwnerNeededDocument::query()
            ->where('active', true)
            ->where('is_required', true)
            ->pluck('id');

        $required = $requiredIds->count();

        if ($required === 0) {
            return ['required' => 0, 'uploaded' => 0, 'approved' => 0];
        }

        $uploaded = StoreOwnerDocument::query()
            ->where('user_id', $userId)
            ->whereIn('document_id', $requiredIds)
            ->count();

        $approved = StoreOwnerDocument::query()
            ->where('user_id', $userId)
            ->whereIn('document_id', $requiredIds)
            ->where('document_status', DriverDocumentStatus::UPLOADED_AND_APPROVED)
            ->count();

        return compact('required', 'uploaded', 'approved');
    }

    /**
     * Required / uploaded / approved counts for a store branch's KYC documents.
     *
     * @return array{required: int, uploaded: int, approved: int}
     */
    protected function storeDocumentStats(int $storeId): array
    {
        $requiredIds = StoreNeededDocument::query()
            ->where('active', true)
            ->where('is_required', true)
            ->pluck('id');

        $required = $requiredIds->count();

        if ($required === 0) {
            return ['required' => 0, 'uploaded' => 0, 'approved' => 0];
        }

        $uploaded = StoreDocument::query()
            ->where('food_store_id', $storeId)
            ->whereIn('document_id', $requiredIds)
            ->count();

        $approved = StoreDocument::query()
            ->where('food_store_id', $storeId)
            ->whereIn('document_id', $requiredIds)
            ->where('document_status', DriverDocumentStatus::UPLOADED_AND_APPROVED)
            ->count();

        return compact('required', 'uploaded', 'approved');
    }

    /** Attach `document_stats` onto a store owner model for Inertia payloads. */
    protected function attachOwnerDocumentStats(Model $owner): Model
    {
        $owner->document_stats = $this->ownerDocumentStats((int) $owner->user_id);

        return $owner;
    }

    /** Attach `document_stats` onto a store branch model for Inertia payloads. */
    protected function attachStoreDocumentStats(Model $store): Model
    {
        $store->document_stats = $this->storeDocumentStats((int) $store->id);

        return $store;
    }
}
