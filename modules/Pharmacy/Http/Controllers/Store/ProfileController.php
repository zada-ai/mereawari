<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreTiming;

/**
 * @group Pharmacy-Store-Profile
 *
 * Store portal branch profile and opening hours.
 */
class ProfileController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the branch profile edit page.
     */
    public function edit(): Response
    {
        if (! $this->portal()->canManageBranchProfile()) {
            abort(403, 'Branch profile is not available for your role.');
        }

        $store = $this->ownedStore()->load('timings');

        return Inertia::render('pharmacy-delivery/store/profile', array_merge($this->portalPageProps(), [
            'store' => $store,
            'openingHours' => $this->formatOpeningHours($store),
        ]));
    }

    /**
     * Update branch profile details and opening hours.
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
            'address' => 'required|string',
            'city' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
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
            'logo' => 'nullable|image|max:2048',
            'banner' => 'nullable|image|max:4096',
            'remove_logo' => 'nullable|boolean',
            'remove_banner' => 'nullable|boolean',
        ]);

        $openingHours = $validated['opening_hours'];
        unset($validated['opening_hours']);

        $validated['slug'] = PharmacyStore::uniqueSlug($validated['name'], $store->id);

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
            'successMessage' => 'Branch profile updated successfully.',
            'store' => $store->fresh('timings'),
        ]);
    }

    /** Persist a logo or banner upload and return its filename. */
    private function storeImage($file, string $prefix): string
    {
        $filename = $prefix.'_'.Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/pharmacy/stores', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored store image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/pharmacy/stores/'.$filename);
    }

    /** Format stored timings for the profile form, or a default week when empty. */
    private function formatOpeningHours(PharmacyStore $store): array
    {
        if ($store->timings->isEmpty()) {
            return collect(PharmacyStoreTiming::defaultWeek())->map(fn ($day) => [
                'day_of_week' => $day['day_of_week'],
                'open_time' => $day['opens_at'],
                'close_time' => $day['closes_at'],
                'is_closed' => $day['is_closed'],
            ])->values()->all();
        }

        return $store->timings
            ->sortBy('day_of_week')
            ->map(fn (PharmacyStoreTiming $timing) => [
                'day_of_week' => $timing->day_of_week,
                'open_time' => $timing->opens_at ? substr((string) $timing->opens_at, 0, 5) : null,
                'close_time' => $timing->closes_at ? substr((string) $timing->closes_at, 0, 5) : null,
                'is_closed' => $timing->is_closed,
            ])
            ->values()
            ->all();
    }

    /** Replace all opening-hour rows for the branch from the form payload. */
    private function syncOpeningHours(PharmacyStore $store, array $openingHours): void
    {
        $store->timings()->delete();

        foreach ($openingHours as $day) {
            $isClosed = filter_var($day['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);

            PharmacyStoreTiming::create([
                'pharmacy_store_id' => $store->id,
                'day_of_week' => (int) $day['day_of_week'],
                'opens_at' => $isClosed ? null : ($day['open_time'] ?? null),
                'closes_at' => $isClosed ? null : ($day['close_time'] ?? null),
                'is_closed' => $isClosed,
            ]);
        }
    }
}
