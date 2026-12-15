<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Models\Cuisine;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\StoreTiming;
use Modules\FoodDelivery\Services\StorePayoutMethodService;

/**
 * @group Food-Store-Profile
 *
 * Store portal branch profile, opening hours, cuisines, and media updates.
 */
class ProfileController extends Controller
{
    use ResolvesStorePortal;

    /**
     * ProfileController constructor.
     *
     * @param StorePayoutMethodService $payoutMethods
     */
    public function __construct(private readonly StorePayoutMethodService $payoutMethods)
    {
    }

    /**
     * Render the branch profile edit page (with payout info when permitted).
     */
    public function edit(): Response
    {
        if (! $this->portal()->canManageBranchProfile()) {
            abort(403, 'Branch profile is not available for your role.');
        }

        $store = $this->ownedStore()->load(['cuisines', 'timings']);

        $props = array_merge($this->portalPageProps(), [
            'store' => $store,
            'openingHours' => $this->formatOpeningHours($store),
            'cuisines' => Cuisine::query()->where('active', true)->orderBy('sort_order')->get(['id', 'name']),
        ]);

        if ($this->portal()->canEditPayout()) {
            $props['payoutInfo'] = $this->payoutMethods->storePortalPayload($store);
        }

        return Inertia::render('food-delivery/store/profile', $props);
    }

    /**
     * Update branch profile details, media, cuisines, and opening hours.
     */
    public function update(Request $request): JsonResponse
    {
        if (! $this->portal()->canManageBranchProfile()) {
            abort(403, 'Branch profile is not available for your role.');
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = $this->ownedStore();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string',
            'landmark' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'postal_code' => 'nullable|string|max:20',
            'city' => 'nullable|string|max:100',
            'is_veg_only' => 'nullable|boolean',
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
            'opening_hours.*.open_time' => 'nullable|date_format:H:i',
            'opening_hours.*.close_time' => 'nullable|date_format:H:i',
            'cuisine_ids' => 'required|array|min:1',
            'cuisine_ids.*' => 'integer|exists:food_cuisines,id',
            'logo' => 'nullable|image|max:2048',
            'banner' => 'nullable|image|max:4096',
            'remove_logo' => 'nullable|boolean',
            'remove_banner' => 'nullable|boolean',
        ]);

        $cuisineIds = $validated['cuisine_ids'];
        $openingHours = $validated['opening_hours'];
        unset($validated['cuisine_ids'], $validated['opening_hours']);

        $validated['slug'] = FoodStore::uniqueSlug($validated['name'], $store->id);
        $validated['is_veg_only'] = filter_var($request->input('is_veg_only', false), FILTER_VALIDATE_BOOLEAN);
        if ($request->exists('auto_accept_orders')) {
            $validated['auto_accept_orders'] = filter_var($request->input('auto_accept_orders'), FILTER_VALIDATE_BOOLEAN);
        } else {
            unset($validated['auto_accept_orders']);
        }
        if ($request->exists('accepts_scheduled_orders')) {
            $validated['accepts_scheduled_orders'] = filter_var($request->input('accepts_scheduled_orders'), FILTER_VALIDATE_BOOLEAN);
        } else {
            unset($validated['accepts_scheduled_orders']);
        }
        if ($request->exists('is_open')) {
            $validated['is_open'] = filter_var($request->input('is_open'), FILTER_VALIDATE_BOOLEAN);
        } else {
            unset($validated['is_open']);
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
        $store->cuisines()->sync($cuisineIds);
        $this->syncOpeningHours($store, $openingHours);

        return response()->json([
            'successMessage' => 'Branch profile updated successfully.',
            'store' => $store->fresh(['cuisines', 'timings']),
        ]);
    }

    /** Format stored timings for the profile form, or a default week when empty. */
    private function formatOpeningHours(FoodStore $store): array
    {
        if ($store->timings->isEmpty()) {
            return StoreTiming::defaultWeek();
        }

        return $store->timings
            ->sortBy('day_of_week')
            ->map(fn (StoreTiming $timing) => [
                'day_of_week' => $timing->day_of_week,
                'open_time' => $timing->open_time ? substr((string) $timing->open_time, 0, 5) : null,
                'close_time' => $timing->close_time ? substr((string) $timing->close_time, 0, 5) : null,
                'is_closed' => $timing->is_closed,
            ])
            ->values()
            ->all();
    }

    /** Replace all opening-hour rows for the branch from the form payload. */
    private function syncOpeningHours(FoodStore $store, array $openingHours): void
    {
        $store->timings()->delete();

        foreach ($openingHours as $day) {
            $isClosed = filter_var($day['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);

            StoreTiming::create([
                'food_store_id' => $store->id,
                'day_of_week' => (int) $day['day_of_week'],
                'open_time' => $isClosed ? null : ($day['open_time'] ?? null),
                'close_time' => $isClosed ? null : ($day['close_time'] ?? null),
                'is_closed' => $isClosed,
            ]);
        }
    }

    /** Store a logo or banner image on the local disk and return its filename. */
    private function storeImage($file, string $prefix): string
    {
        $filename = $prefix.'_'.Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/food/stores', $filename, 'local');

        return $filename;
    }

    /** Delete a store logo/banner file from the local disk. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/food/stores/'.$filename);
    }
}
