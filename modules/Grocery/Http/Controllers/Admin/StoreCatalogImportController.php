<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ServesBulkImport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Models\GroceryStore;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Grocery-Admin-Store-Catalog-Import
 *
 * An administrator bulk-uploads products for any branch: the same template, preview, confirm and problem list the branch
 * itself gets, recorded as an admin upload.
 */
class StoreCatalogImportController extends Controller
{
    use ServesBulkImport;

    private const MODULE = 'grocery';

    public function page(int $storeId): Response
    {
        return Inertia::render('grocery-delivery/admin/stores/catalog/import', [
            'store' => GroceryStore::with('user')->findOrFail($storeId),
            'limits' => $this->bulkLimits(),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function template(Request $request, int $storeId): StreamedResponse
    {
        return $this->bulkTemplate($request, self::MODULE, GroceryStore::findOrFail($storeId)->id, 'grocery-products');
    }

    public function export(Request $request, int $storeId): StreamedResponse
    {
        return $this->bulkExport($request, self::MODULE, GroceryStore::findOrFail($storeId)->id, 'grocery-products');
    }

    public function history(int $storeId): JsonResponse
    {
        return $this->bulkHistory(self::MODULE, GroceryStore::findOrFail($storeId)->id);
    }

    public function start(Request $request, int $storeId): JsonResponse
    {
        return $this->demoBlock() ?? $this->bulkStart($request, self::MODULE, GroceryStore::findOrFail($storeId)->id, $request->user()?->id, 'admin');
    }

    public function show(int $storeId, int $id): JsonResponse
    {
        return $this->bulkShow(self::MODULE, GroceryStore::findOrFail($storeId)->id, $id);
    }

    public function confirm(int $storeId, int $id): JsonResponse
    {
        return $this->demoBlock() ?? $this->bulkConfirm(self::MODULE, GroceryStore::findOrFail($storeId)->id, $id);
    }

    public function report(int $storeId, int $id): StreamedResponse
    {
        return $this->bulkReport(self::MODULE, GroceryStore::findOrFail($storeId)->id, $id);
    }

    private function demoBlock(): ?JsonResponse
    {
        return env('APP_FOR') === 'demo' ? response()->json(['alertMessage' => 'You are not Authorized'], 403) : null;
    }
}
