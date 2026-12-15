<?php

namespace Modules\Ecommerce\Http\Controllers\Store;

use App\Http\Controllers\Concerns\ServesBulkImport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Ecommerce-Store-Product-Import
 *
 * Bulk upload of products (with variants, options and specs) from a CSV, Excel or JSON file: download a template,
 * upload to get a preview, confirm to save, download the list of anything that was skipped. The older "Bulk update"
 * page (price and stock by SKU) stays for quick edits.
 */
class ProductImportController extends Controller
{
    use ResolvesStorePortal;
    use ServesBulkImport;

    private const MODULE = 'ecommerce';

    public function page(): Response
    {
        if (! $this->portal()->canManageInventory()) {
            abort(403, 'Catalog management is not available for your role.');
        }

        return Inertia::render('ecommerce/store/catalog/product-upload', array_merge($this->portalPageProps(), [
            'store' => $this->ownedStore(),
            'limits' => $this->bulkLimits(),
        ]));
    }

    public function template(Request $request): StreamedResponse|JsonResponse
    {
        return $this->requireInventoryAccess() ?? $this->bulkTemplate($request, self::MODULE, $this->ownedStore()->id, 'ecommerce-products');
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        return $this->requireInventoryAccess() ?? $this->bulkExport($request, self::MODULE, $this->ownedStore()->id, 'ecommerce-products');
    }

    public function history(): JsonResponse
    {
        return $this->requireInventoryAccess() ?? $this->bulkHistory(self::MODULE, $this->ownedStore()->id);
    }

    public function start(Request $request): JsonResponse
    {
        return $this->requireInventoryAccess() ?? $this->demoBlock() ?? $this->bulkStart($request, self::MODULE, $this->ownedStore()->id, $request->user()?->id, 'store');
    }

    public function show(int $id): JsonResponse
    {
        return $this->requireInventoryAccess() ?? $this->bulkShow(self::MODULE, $this->ownedStore()->id, $id);
    }

    public function confirm(int $id): JsonResponse
    {
        return $this->requireInventoryAccess() ?? $this->demoBlock() ?? $this->bulkConfirm(self::MODULE, $this->ownedStore()->id, $id);
    }

    public function report(int $id): StreamedResponse|JsonResponse
    {
        return $this->requireInventoryAccess() ?? $this->bulkReport(self::MODULE, $this->ownedStore()->id, $id);
    }

    private function demoBlock(): ?JsonResponse
    {
        return env('APP_FOR') === 'demo' ? response()->json(['alertMessage' => 'You are not Authorized'], 403) : null;
    }
}
