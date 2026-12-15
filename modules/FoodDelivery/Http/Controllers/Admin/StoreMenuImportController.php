<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ServesBulkImport;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodStore;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Food-Admin-Store-Menu-Import
 *
 * An administrator bulk-uploads menu items for any branch: the same template, preview, confirm and problem list the branch
 * itself gets, recorded as an admin upload.
 */
class StoreMenuImportController extends Controller
{
    use ServesBulkImport;

    private const MODULE = 'food';

    public function page(int $storeId): Response
    {
        return Inertia::render('food-delivery/admin/stores/menu/import', [
            'store' => FoodStore::with('user')->findOrFail($storeId),
            'limits' => $this->bulkLimits(),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function template(Request $request, int $storeId): StreamedResponse
    {
        return $this->bulkTemplate($request, self::MODULE, FoodStore::findOrFail($storeId)->id, 'food-menu');
    }

    public function export(Request $request, int $storeId): StreamedResponse
    {
        return $this->bulkExport($request, self::MODULE, FoodStore::findOrFail($storeId)->id, 'food-menu');
    }

    public function history(int $storeId): JsonResponse
    {
        return $this->bulkHistory(self::MODULE, FoodStore::findOrFail($storeId)->id);
    }

    public function start(Request $request, int $storeId): JsonResponse
    {
        return $this->demoBlock() ?? $this->bulkStart($request, self::MODULE, FoodStore::findOrFail($storeId)->id, $request->user()?->id, 'admin');
    }

    public function show(int $storeId, int $id): JsonResponse
    {
        return $this->bulkShow(self::MODULE, FoodStore::findOrFail($storeId)->id, $id);
    }

    public function confirm(int $storeId, int $id): JsonResponse
    {
        return $this->demoBlock() ?? $this->bulkConfirm(self::MODULE, FoodStore::findOrFail($storeId)->id, $id);
    }

    public function report(int $storeId, int $id): StreamedResponse
    {
        return $this->bulkReport(self::MODULE, FoodStore::findOrFail($storeId)->id, $id);
    }

    private function demoBlock(): ?JsonResponse
    {
        return env('APP_FOR') === 'demo' ? response()->json(['alertMessage' => 'You are not Authorized'], 403) : null;
    }
}
