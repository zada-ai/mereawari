<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;

/**
 * @group Ecommerce-Service-AdminCounts
 *
 * The two numbers the admin sidebar shows next to the approval queues: sellers and branches waiting for approval.
 * Same rule as the queue pages (`queue=pending`: not approved and not suspended), so the badge always matches the list
 * it opens.
 */
class EcommerceAdminCounts
{
    /** @return array{pending_owners: int, pending_stores: int} */
    public function menu(): array
    {
        return [
            'pending_owners' => EcommerceStoreOwner::query()->where('approve', false)->where('status', '!=', 'suspended')->count(),
            'pending_stores' => EcommerceStore::query()->where('approve', false)->where('status', '!=', 'suspended')->count(),
        ];
    }
}
