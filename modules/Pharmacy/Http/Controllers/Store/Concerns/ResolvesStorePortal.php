<?php

namespace Modules\Pharmacy\Http\Controllers\Store\Concerns;

use Illuminate\Http\JsonResponse;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Services\StorePortalContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * @group Pharmacy-Store-Concerns
 *
 * Shared helpers for resolving portal context, branch ownership, and role gates.
 */
trait ResolvesStorePortal
{
    /** Resolve the current store portal context from the container. */
    protected function portal(): StorePortalContext
    {
        return app(StorePortalContext::class);
    }

    /**
     * Shared Inertia props for store portal pages (owner, branch, permissions).
     *
     * @return array<string, mixed>
     */
    protected function portalPageProps(): array
    {
        return $this->portal()->inertiaProps();
    }

    /** Resolve the active owned branch, or a specific store by id when given. */
    protected function ownedStore(?int $storeId = null): PharmacyStore
    {
        if ($storeId) {
            return $this->portal()->ownedStore($storeId);
        }

        return $this->portal()->resolveCurrentStore();
    }

    /** Abort unless the current user can manage team/staff. */
    protected function requireStaffManagement(): void
    {
        if (! $this->portal()->canManageStaff()) {
            abort(Response::HTTP_FORBIDDEN, 'Team management is available to store owners only.');
        }
    }

    /** Return a 403 JSON response unless the user can manage the catalog. */
    protected function requireInventoryAccess(): ?JsonResponse
    {
        if (! $this->portal()->canManageInventory()) {
            return response()->json([
                'alertMessage' => 'Catalog management is not available for your role or branch status.',
            ], 403);
        }

        return null;
    }

    /** Return a 403 JSON response unless the user can manage orders. */
    protected function requireOrderAccess(): ?JsonResponse
    {
        if (! $this->portal()->canManageOrders()) {
            return response()->json([
                'alertMessage' => 'Order management is available after your branch is approved and active.',
            ], 403);
        }

        return null;
    }

    /** Abort unless POS is available for the current portal account. */
    protected function ensurePosAccess(): void
    {
        if (! $this->portal()->canUsePos()) {
            abort(Response::HTTP_FORBIDDEN, 'POS is not available for this account.');
        }
    }

    /** Return a 403 JSON response unless POS access is allowed. */
    protected function requirePosAccess(): ?JsonResponse
    {
        if (! $this->portal()->canUsePos()) {
            return response()->json([
                'alertMessage' => 'POS is available after your branch is approved and active.',
            ], 403);
        }

        return null;
    }

    /** Abort unless the current user can view reports. */
    protected function requireReportsAccess(): void
    {
        if (! $this->portal()->canViewReports()) {
            abort(Response::HTTP_FORBIDDEN, 'Reports are not available for your role.');
        }
    }

    /** Abort unless the current user can edit payout settings. */
    protected function requirePayoutAccess(): void
    {
        if (! $this->portal()->canEditPayout()) {
            abort(Response::HTTP_FORBIDDEN, 'Payout settings are available to store owners only.');
        }
    }

    /** Abort unless the current user can manage promos and offers. */
    protected function requirePromoAccess(): void
    {
        if (! $this->portal()->canManagePromos()) {
            abort(Response::HTTP_FORBIDDEN, 'Promotions are not available for your role.');
        }
    }

    /** Abort unless the current user can manage owner KYC documents. */
    protected function requireOwnerDocumentsAccess(): void
    {
        if (! $this->portal()->canManageOwnerDocuments()) {
            abort(Response::HTTP_FORBIDDEN, 'Owner documents are available to store owners only.');
        }
    }

    /** Abort unless the current user can manage branch KYC documents. */
    protected function requireBranchDocumentsAccess(): void
    {
        if (! $this->portal()->canManageBranchDocuments()) {
            abort(Response::HTTP_FORBIDDEN, 'Branch documents are not available for your role.');
        }
    }

    /** Abort unless the current user can verify/reject prescriptions (owner or Pharmacist role). */
    protected function ensurePrescriptionAccess(): void
    {
        if (! $this->portal()->canVerifyPrescriptions()) {
            abort(Response::HTTP_FORBIDDEN, 'Prescription review is available to the store owner and Pharmacist staff only.');
        }
    }

    /** Return a 403 JSON response unless the current user can verify/reject prescriptions. */
    protected function requirePrescriptionAccess(): ?JsonResponse
    {
        if (! $this->portal()->canVerifyPrescriptions()) {
            return response()->json([
                'alertMessage' => 'Prescription review is available to the store owner and Pharmacist staff only.',
            ], 403);
        }

        return null;
    }
}
