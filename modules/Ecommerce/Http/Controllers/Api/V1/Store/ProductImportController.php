<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Concerns\ServesBulkImport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Services\StorePortalContext;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Ecommerce-Store-Api-Product-Import
 *
 * Bulk upload of products (variants, options, specs) from a CSV, Excel or JSON file for the store app or a script:
 * download a template, upload the file (checked right away or in the background), poll the upload, confirm it,
 * download the list of problems. Files up to a couple of hundred products are checked before the upload call returns;
 * bigger ones need the queue worker.
 */
class ProductImportController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;
    use ServesBulkImport;

    private const MODULE = 'ecommerce';

    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    public function template(Request $request): StreamedResponse
    {
        return $this->bulkTemplate($request, self::MODULE, $this->storeId(), 'ecommerce-products');
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->bulkExport($request, self::MODULE, $this->storeId(), 'ecommerce-products');
    }

    public function history(): JsonResponse
    {
        return $this->wrap($this->bulkHistory(self::MODULE, $this->storeId()));
    }

    public function start(Request $request): JsonResponse
    {
        $storeId = $this->storeId(write: true);

        return $this->wrap($this->bulkStart($request, self::MODULE, $storeId, $request->user()?->id, 'store'));
    }

    public function show(int $id): JsonResponse
    {
        return $this->wrap($this->bulkShow(self::MODULE, $this->storeId(), $id));
    }

    public function confirm(int $id): JsonResponse
    {
        $storeId = $this->storeId(write: true);

        return $this->wrap($this->bulkConfirm(self::MODULE, $storeId, $id));
    }

    public function report(int $id): StreamedResponse
    {
        return $this->bulkReport(self::MODULE, $this->storeId(), $id);
    }

    private function storeId(bool $write = false): int
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);
        if ($write) {
            $this->denyIfDemo();
        }

        return $this->portal->resolveCurrentStore()->id;
    }

    private function wrap(JsonResponse $response): JsonResponse
    {
        return $this->success(json_decode($response->getContent(), true), [], $response->status());
    }
}
