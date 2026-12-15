<?php

namespace Modules\Pharmacy\Http\Controllers\Api\Concerns;

use Modules\Pharmacy\Services\StorePortalContext;

/**
 * @group Pharmacy-Api-Store-Portal-Auth
 *
 * Shared authorization guards for store-portal API controllers.
 */
trait AuthorizesStorePortal
{
    protected function authorizeStorePortal(): StorePortalContext
    {
        $portal = app(StorePortalContext::class);
        $owner = $portal->owner();

        if (! $owner->active) {
            abort(403, 'Store owner account is inactive.');
        }

        if ($portal->isStaff() && ! $portal->staff()?->active) {
            abort(403, 'Staff account is inactive.');
        }

        return $portal;
    }

    protected function authorizeStoreOrders(StorePortalContext $portal): void
    {
        if (! $portal->owner()->approve) {
            abort(403, 'Store owner account is not approved.');
        }

        if (! $portal->canManageOrders()) {
            abort(403, 'Order management is not available for the current branch.');
        }
    }

    protected function authorizeStoreInventory(StorePortalContext $portal): void
    {
        if (! $portal->canManageInventory()) {
            abort(403, 'Catalog management is not available for your role or branch status.');
        }
    }

    protected function authorizeStoreReports(StorePortalContext $portal): void
    {
        if (! $portal->canViewReports()) {
            abort(403, 'Reports are not available for your role.');
        }
    }

    protected function authorizeStoreStaff(StorePortalContext $portal): void
    {
        if (! $portal->canManageStaff()) {
            abort(403, 'Team management is available to store owners only.');
        }
    }

    protected function authorizeStoreBranchProfile(StorePortalContext $portal): void
    {
        if (! $portal->canManageBranchProfile()) {
            abort(403, 'Branch profile is not available for your role.');
        }
    }

    protected function authorizeStorePayout(StorePortalContext $portal): void
    {
        if (! $portal->canEditPayout()) {
            abort(403, 'Payout details are not available for your role.');
        }
    }

    protected function authorizeStorePos(StorePortalContext $portal): void
    {
        if (! $portal->owner()->approve) {
            abort(403, 'Store owner account is not approved.');
        }

        if (! $portal->canUsePos()) {
            abort(403, 'POS is not available for the current branch.');
        }
    }

    protected function authorizeStorePromos(StorePortalContext $portal): void
    {
        if (! $portal->canManagePromos()) {
            abort(403, 'Promotions are not available for your role.');
        }
    }

    protected function authorizeOwnerDocuments(StorePortalContext $portal): void
    {
        if (! $portal->canManageOwnerDocuments()) {
            abort(403, 'Owner documents are available to store owners only.');
        }
    }

    protected function authorizeBranchDocuments(StorePortalContext $portal): void
    {
        if (! $portal->canManageBranchDocuments()) {
            abort(403, 'Branch documents are not available for your role.');
        }
    }

    protected function authorizePrescriptions(StorePortalContext $portal): void
    {
        if (! $portal->canVerifyPrescriptions()) {
            abort(403, 'Prescription review is available to the store owner and Pharmacist staff only.');
        }
    }

    protected function denyIfDemo(): void
    {
        if (env('APP_FOR') === 'demo') {
            abort(403, 'You are not Authorized');
        }
    }
}
