<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\Concerns;

use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Api-Store-Portal-Auth
 *
 * Shared authorization guards for store-portal API controllers.
 */
trait AuthorizesStorePortal
{
    /**
     * Resolve the store portal context and abort if owner/staff is inactive.
     */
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

    /**
     * Abort unless the portal owner is approved and can manage orders for the branch.
     */
    protected function authorizeStoreOrders(StorePortalContext $portal): void
    {
        if (! $portal->owner()->approve) {
            abort(403, 'Store owner account is not approved.');
        }

        if (! $portal->canManageOrders()) {
            abort(403, 'Order management is not available for the current branch.');
        }
    }

    /**
     * Abort unless the portal owner is approved and can use POS for the branch.
     */
    protected function authorizeStorePos(StorePortalContext $portal): void
    {
        if (! $portal->owner()->approve) {
            abort(403, 'Store owner account is not approved.');
        }

        if (! $portal->canUsePos()) {
            abort(403, 'POS is not available for the current branch.');
        }
    }

    /**
     * Abort unless the actor can manage the branch menu.
     */
    protected function authorizeStoreMenu(StorePortalContext $portal): void
    {
        if (! $portal->canManageMenu()) {
            abort(403, 'Menu management is not available for your role or branch status.');
        }
    }

    /**
     * Abort unless the actor can manage promos and offers.
     */
    protected function authorizeStorePromos(StorePortalContext $portal): void
    {
        if (! $portal->canManagePromos()) {
            abort(403, 'Promotions are not available for your role.');
        }
    }

    /**
     * Abort unless the actor can view reports.
     */
    protected function authorizeStoreReports(StorePortalContext $portal): void
    {
        if (! $portal->canViewReports()) {
            abort(403, 'Reports are not available for your role.');
        }
    }

    /**
     * Abort unless the actor can manage staff (owners only).
     */
    protected function authorizeStoreStaff(StorePortalContext $portal): void
    {
        if (! $portal->canManageStaff()) {
            abort(403, 'Team management is available to store owners only.');
        }
    }

    /**
     * Abort unless the actor can edit the branch profile.
     */
    protected function authorizeStoreBranchProfile(StorePortalContext $portal): void
    {
        if (! $portal->canManageBranchProfile()) {
            abort(403, 'Branch profile is not available for your role.');
        }
    }

    /**
     * Abort unless the actor can edit payout account details.
     */
    protected function authorizeStorePayout(StorePortalContext $portal): void
    {
        if (! $portal->canEditPayout()) {
            abort(403, 'Payout details are not available for your role.');
        }
    }

    /**
     * Abort unless the actor can manage owner KYC documents.
     */
    protected function authorizeOwnerDocuments(StorePortalContext $portal): void
    {
        if (! $portal->canManageOwnerDocuments()) {
            abort(403, 'Owner documents are available to store owners only.');
        }
    }

    /**
     * Abort unless the actor can manage branch KYC documents.
     */
    protected function authorizeBranchDocuments(StorePortalContext $portal): void
    {
        if (! $portal->canManageBranchDocuments()) {
            abort(403, 'Branch documents are not available for your role.');
        }
    }

    /**
     * Block mutating operations in demo mode (same gate as the store portal).
     */
    protected function denyIfDemo(): void
    {
        if (env('APP_FOR') === 'demo') {
            abort(403, 'You are not Authorized');
        }
    }
}
