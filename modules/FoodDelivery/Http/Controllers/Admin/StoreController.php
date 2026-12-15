<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Base\Constants\Masters\DriverDocumentStatus;
use App\Http\Controllers\Controller;
use App\Models\Admin\ServiceLocation;
use App\Models\Admin\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\BuildsDocumentStats;
use Modules\FoodDelivery\Models\Cuisine;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\StoreDocument;
use Modules\FoodDelivery\Models\StoreNeededDocument;
use Modules\FoodDelivery\Models\StoreTiming;

/**
 * @group Food-Admin-Stores
 *
 * Manage restaurant branches (stores) in the admin panel.
 */
class StoreController extends Controller
{
    use BuildsDocumentStats;

    /**
     * Render the all-stores list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/admin/stores/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the pending-approval stores list Inertia page.
     */
    public function pendingIndex(): Response
    {
        return Inertia::render('food-delivery/admin/pending-stores/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the approved stores list Inertia page.
     */
    public function approvedIndex(): Response
    {
        return Inertia::render('food-delivery/admin/approved-stores/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create-store form Inertia page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('food-delivery/admin/stores/create', $this->formOptions($request->integer('owner_id') ?: null));
    }

    /**
     * Render the edit-store form Inertia page.
     */
    public function edit(int $id): Response
    {
        $store = FoodStore::with(['cuisines', 'user', 'timings'])->findOrFail($id);
        $store->cuisine_ids = $store->cuisines->pluck('id');
        $store->opening_hours = $this->formatOpeningHours($store);

        return Inertia::render('food-delivery/admin/stores/create', array_merge($this->formOptions($store->user_id), [
            'store' => $store,
        ]));
    }

    /**
     * Paginated JSON list of stores with optional filters and document stats.
     */
    public function list(Request $request): JsonResponse
    {
        $query = FoodStore::query()
            ->with(['user', 'cuisines', 'serviceLocation', 'zone'])
            ->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('branch_code', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'like', '%'.$search.'%'));
            });
        }

        if ($request->filled('owner_id')) {
            $query->where('user_id', (int) $request->input('owner_id'));
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        if ($request->filled('approve')) {
            $query->where('approve', (int) $request->input('approve') === 1);
        }

        if ($request->input('queue') === 'pending') {
            $query->where('approve', false)->where('status', '!=', 'suspended');
        }

        if ($request->input('queue') === 'approved') {
            $query->where('approve', true);
        }

        if ($workflowStatus = $request->input('workflow_status')) {
            $query->where('status', $workflowStatus);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);
        $items = collect($results->items())
            ->map(fn (FoodStore $store) => $this->attachStoreDocumentStats($store))
            ->values()
            ->all();

        return response()->json([
            'results' => $items,
            'paginator' => $results,
        ]);
    }

    /**
     * Attempt to approve a store after owner and document checks.
     */
    public function tryApprove(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = FoodStore::findOrFail($id);
        $owner = FoodStoreOwner::query()->where('user_id', $store->user_id)->first();

        if (! $owner?->approve) {
            return response()->json([
                'alertMessage' => 'Store owner must be approved before approving this branch.',
            ], 422);
        }

        if (! $this->storeRequiredDocumentsApproved($store)) {
            return response()->json(['data' => 'uploaddocument']);
        }

        $store->update([
            'approve' => true,
            'active' => true,
            'status' => 'approved',
        ]);

        return response()->json([
            'status' => 'success',
            'successMessage' => 'Restaurant branch approved successfully.',
        ]);
    }

    /**
     * JSON list of active zones for a service location (create/edit form).
     */
    public function zones(Request $request): JsonResponse
    {
        $request->validate([
            'service_location_id' => 'required|uuid|exists:service_locations,id',
        ]);

        $zones = Zone::query()
            ->where('active', true)
            ->where('service_location_id', $request->input('service_location_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'service_location_id']);

        return response()->json(['zones' => $zones]);
    }

    /**
     * Create a new restaurant branch.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validateStore($request);
        $cuisineIds = $validated['cuisine_ids'];
        $openingHours = $validated['opening_hours'];
        unset($validated['cuisine_ids'], $validated['opening_hours']);

        $store = FoodStore::create($validated);

        if ($request->hasFile('logo')) {
            $store->logo = $this->storeImage($request->file('logo'), 'logo');
        }

        if ($request->hasFile('banner')) {
            $store->banner = $this->storeImage($request->file('banner'), 'banner');
        }

        $store->save();
        $store->cuisines()->sync($cuisineIds);
        $this->syncOpeningHours($store, $openingHours);

        return response()->json([
            'successMessage' => 'Restaurant branch created successfully.',
            'store' => $store->load(['user', 'cuisines', 'serviceLocation', 'zone', 'timings']),
        ], 201);
    }

    /**
     * Update an existing restaurant branch.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = FoodStore::findOrFail($id);
        $validated = $this->validateStore($request, $store->id);
        $cuisineIds = $validated['cuisine_ids'];
        $openingHours = $validated['opening_hours'];
        unset($validated['cuisine_ids'], $validated['opening_hours']);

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
            'successMessage' => 'Restaurant branch updated successfully.',
            'store' => $store->fresh(['user', 'cuisines', 'serviceLocation', 'zone', 'timings']),
        ], 201);
    }

    /**
     * Delete a restaurant branch and its images.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = FoodStore::findOrFail($id);

        if ($store->logo) {
            $this->deleteImage($store->logo);
        }

        if ($store->banner) {
            $this->deleteImage($store->banner);
        }

        $store->delete();

        return response()->json([
            'successMessage' => 'Restaurant branch deleted successfully.',
        ]);
    }

    /**
     * Toggle store active/approve/open status or suspend the branch.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_stores,id',
            'field' => 'required|string|in:active,approve,is_open,suspend',
            'status' => 'required_if:field,active,approve,is_open|boolean',
        ]);

        $store = FoodStore::findOrFail($validated['id']);

        if ($validated['field'] === 'suspend') {
            $store->update([
                'status' => 'suspended',
                'active' => false,
                'approve' => false,
                'is_open' => false,
            ]);

            return response()->json([
                'successMessage' => 'Restaurant branch suspended successfully.',
            ]);
        }

        if ($validated['field'] === 'approve' && $validated['status']) {
            $owner = FoodStoreOwner::query()->where('user_id', $store->user_id)->first();
            if (! $owner?->approve) {
                return response()->json([
                    'alertMessage' => 'Store owner must be approved before approving this branch.',
                ], 422);
            }
            if (! $this->storeRequiredDocumentsApproved($store)) {
                return response()->json([
                    'alertMessage' => 'All required branch documents must be uploaded and approved first.',
                ], 422);
            }
        }

        $store->{$validated['field']} = $validated['status'];

        if ($validated['field'] === 'approve') {
            $store->status = $validated['status'] ? 'approved' : 'pending';
        }

        $store->save();

        return response()->json([
            'successMessage' => 'Restaurant status updated successfully.',
        ]);
    }

    /** Shared owners, locations, and cuisines for create/edit forms. */
    private function formOptions(?int $ownerUserId = null): array
    {
        $owners = FoodStoreOwner::with('user')
            ->orderBy('company_name')
            ->get()
            ->map(fn (FoodStoreOwner $owner) => [
                'id' => $owner->user_id,
                'label' => trim(($owner->company_name ?: $owner->user?->name).' ('.$owner->user?->mobile.')'),
            ]);

        $serviceLocations = function_exists('get_user_locations')
            ? get_user_locations(auth()->user())
            : ServiceLocation::active()->get();

        return [
            'owners' => $owners,
            'serviceLocations' => $serviceLocations,
            'cuisines' => Cuisine::query()->where('active', true)->orderBy('sort_order')->get(['id', 'name']),
            'selectedOwnerId' => $ownerUserId,
            'googleMapKey' => get_map_settings('google_map_key'),
            'app_for' => env('APP_FOR'),
        ];
    }

    /** Validate and normalize store create/update payload. */
    private function validateStore(Request $request, ?int $storeId = null): array
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'name' => 'required|string|max:255',
            'branch_code' => 'nullable|string|max:50',
            'service_location_id' => 'required|uuid|exists:service_locations,id',
            'zone_id' => 'nullable|uuid|exists:zones,id',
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
            'admin_commission' => 'nullable|numeric|min:0',
            'commission_type' => 'nullable|string|in:1,0,percent,fixed,flat',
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

        $validated['slug'] = FoodStore::uniqueSlug($validated['name'], $storeId);
        $validated['is_veg_only'] = filter_var($request->input('is_veg_only', false), FILTER_VALIDATE_BOOLEAN);
        $validated['auto_accept_orders'] = filter_var($request->input('auto_accept_orders', false), FILTER_VALIDATE_BOOLEAN);
        $validated['accepts_scheduled_orders'] = filter_var($request->input('accepts_scheduled_orders', false), FILTER_VALIDATE_BOOLEAN);
        $validated['is_open'] = filter_var($request->input('is_open', true), FILTER_VALIDATE_BOOLEAN);

        if ($request->filled('admin_commission')) {
            $validated['admin_commission'] = (float) $request->input('admin_commission');
        } else {
            $validated['admin_commission'] = null;
        }

        if ($request->filled('commission_type')) {
            $validated['commission_type'] = (string) $request->input('commission_type');
        } else {
            $validated['commission_type'] = null;
        }

        foreach ($request->input('opening_hours', []) as $index => $day) {
            $isClosed = filter_var($day['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (! $isClosed && (empty($day['open_time']) || empty($day['close_time']))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "opening_hours.{$index}.open_time" => ['Open and close times are required when the day is not marked closed.'],
                ]);
            }
        }

        if (! $storeId) {
            $validated['approve'] = false;
            $validated['active'] = false;
            $validated['status'] = 'pending';
        }

        return $validated;
    }

    /** Persist a logo or banner upload and return its filename. */
    private function storeImage($file, string $prefix): string
    {
        $filename = $prefix.'_'.Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/food/stores', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored store image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/food/stores/'.$filename);
    }

    /** Whether every required branch document is uploaded and approved. */
    private function storeRequiredDocumentsApproved(FoodStore $store): bool
    {
        $requiredIds = StoreNeededDocument::query()
            ->where('active', true)
            ->where('is_required', true)
            ->pluck('id');

        if ($requiredIds->isEmpty()) {
            return true;
        }

        $approvedCount = StoreDocument::query()
            ->where('food_store_id', $store->id)
            ->whereIn('document_id', $requiredIds)
            ->where('document_status', DriverDocumentStatus::UPLOADED_AND_APPROVED)
            ->count();

        return $approvedCount === $requiredIds->count();
    }

    /** Map store timings into the seven-day opening-hours form shape. */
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

    /** Replace all weekly opening hours for a store. */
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
}
