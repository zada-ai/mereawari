<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStoreTiming;
use Modules\Grocery\Services\StorePortalContext;

/**
 * @group Grocery-Store-Api-Profile
 *
 * Store mobile branch profile and opening-hours endpoints.
 */
class ProfileController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    public function show(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreBranchProfile($portal);

        $store = $this->portal->resolveCurrentStore()->load('timings');

        return $this->success(['store' => $store, 'opening_hours' => $this->formatOpeningHours($store)]);
    }

    public function update(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreBranchProfile($portal);
        $this->denyIfDemo();

        $store = $this->portal->resolveCurrentStore();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'address' => 'required|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'postal_code' => 'nullable|string|max:20',
            'city' => 'nullable|string|max:100',
            'delivery_radius_km' => 'nullable|numeric|min:0',
            'minimum_order_value' => 'nullable|numeric|min:0',
            'delivery_fee_type' => 'required|string|in:flat,distance,both',
            'delivery_fee_flat' => 'nullable|numeric|min:0',
            'delivery_fee_per_km' => 'nullable|numeric|min:0',
            'delivery_fee_base_distance' => 'nullable|numeric|min:0',
            'preparation_time_mins' => 'nullable|integer|min:1',
            'auto_accept_orders' => 'nullable|boolean',
            'accepts_scheduled_orders' => 'nullable|boolean',
            'is_open' => 'nullable|boolean',
            'opening_hours' => 'required|array|size:7',
            'opening_hours.*.day_of_week' => 'required|integer|between:0,6',
            'opening_hours.*.is_closed' => 'nullable|boolean',
            'opening_hours.*.opens_at' => 'nullable|date_format:H:i',
            'opening_hours.*.closes_at' => 'nullable|date_format:H:i',
            'logo' => 'nullable|image|max:2048',
            'banner' => 'nullable|image|max:4096',
            'remove_logo' => 'nullable|boolean',
            'remove_banner' => 'nullable|boolean',
        ]);

        $openingHours = $validated['opening_hours'];
        unset($validated['opening_hours']);

        $validated['slug'] = GroceryStore::uniqueSlug($validated['name'], $store->id);

        foreach (['auto_accept_orders', 'accepts_scheduled_orders', 'is_open'] as $flag) {
            if ($request->exists($flag)) {
                $validated[$flag] = filter_var($request->input($flag), FILTER_VALIDATE_BOOLEAN);
            } else {
                unset($validated[$flag]);
            }
        }

        if ($request->boolean('remove_logo') && $store->logo) {
            $this->deleteImage($store->logo);
            $validated['logo'] = null;
        }

        if ($request->boolean('remove_banner') && $store->banner) {
            $this->deleteImage($store->banner);
            $validated['banner'] = null;
        }

        if ($request->hasFile('logo')) {
            if ($store->logo) {
                $this->deleteImage($store->logo);
            }
            $validated['logo'] = $this->storeImage($request->file('logo'), 'logo');
        }

        if ($request->hasFile('banner')) {
            if ($store->banner) {
                $this->deleteImage($store->banner);
            }
            $validated['banner'] = $this->storeImage($request->file('banner'), 'banner');
        }

        $store->update($validated);
        $this->syncOpeningHours($store, $openingHours);

        return response()->json([
            'success' => true,
            'message' => 'Branch profile updated successfully.',
            'data' => [
                'store' => $store->fresh(['timings']),
                'opening_hours' => $this->formatOpeningHours($store->fresh(['timings'])),
            ],
        ]);
    }

    private function formatOpeningHours(GroceryStore $store): array
    {
        if ($store->timings->isEmpty()) {
            return GroceryStoreTiming::defaultWeek();
        }

        return $store->timings->sortBy('day_of_week')->map(fn (GroceryStoreTiming $timing) => [
            'day_of_week' => $timing->day_of_week,
            'opens_at' => $timing->opens_at ? substr((string) $timing->opens_at, 0, 5) : null,
            'closes_at' => $timing->closes_at ? substr((string) $timing->closes_at, 0, 5) : null,
            'is_closed' => $timing->is_closed,
        ])->values()->all();
    }

    private function syncOpeningHours(GroceryStore $store, array $openingHours): void
    {
        $store->timings()->delete();

        foreach ($openingHours as $day) {
            $isClosed = filter_var($day['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);

            GroceryStoreTiming::create([
                'grocery_store_id' => $store->id,
                'day_of_week' => (int) $day['day_of_week'],
                'opens_at' => $isClosed ? null : ($day['opens_at'] ?? null),
                'closes_at' => $isClosed ? null : ($day['closes_at'] ?? null),
                'is_closed' => $isClosed,
            ]);
        }
    }

    private function storeImage($file, string $prefix): string
    {
        $filename = $prefix.'_'.Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/grocery/stores', $filename, 'local');

        return $filename;
    }

    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/grocery/stores/'.$filename);
    }
}
