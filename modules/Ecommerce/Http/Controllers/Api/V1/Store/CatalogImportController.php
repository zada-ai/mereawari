<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Services\EcommerceBulkImportService;
use Modules\Ecommerce\Services\StorePortalContext;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Ecommerce-Store-Api-BulkImport
 *
 * Download the catalogue as CSV, change prices and stock in a spreadsheet, upload it to see what would change, then apply it.
 */
class CatalogImportController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    public function __construct(private readonly EcommerceBulkImportService $import, private readonly StorePortalContext $portal)
    {
    }

    /** The web portal's page; everything it does goes through the two endpoints below. */
    public function page(): InertiaResponse
    {
        $this->authorizeInventory();

        return Inertia::render('ecommerce/store/catalog/import', $this->portal->inertiaProps());
    }

    public function export(): StreamedResponse
    {
        $store = $this->authorizeInventory();
        [$header, $rows] = $this->import->export($store);

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header, ',', '"', '');
            foreach ($rows as $row) {
                // A spreadsheet runs text that starts with = + - @ as a formula: neutralise names a seller typed.
                fputcsv($out, array_map(fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v, $row), ',', '"', '');
            }
            fclose($out);
        }, 'catalogue-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @bodyParam file file required The CSV.
     * @bodyParam apply boolean Send true to write the changes; without it nothing is written and the response says what would change. Example: false
     */
    public function import(Request $request): JsonResponse
    {
        $store = $this->authorizeInventory();
        $v = $request->validate([
            'file' => ['required', 'file', 'max:1024'],
            'apply' => ['nullable', 'boolean'],
        ]);
        $apply = (bool) ($v['apply'] ?? false);
        if ($apply) {
            $this->denyIfDemo();
        }

        return $this->success($this->import->run($store, (string) file_get_contents($request->file('file')->getRealPath()), $apply));
    }

    private function authorizeInventory()
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        return $this->portal->resolveCurrentStore();
    }
}
