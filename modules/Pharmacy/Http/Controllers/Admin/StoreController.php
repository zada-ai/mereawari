<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Base\Constants\Masters\DriverDocumentStatus;
use App\Http\Controllers\Controller;
use App\Models\Admin\ServiceLocation;
use App\Models\Admin\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreDocument;
use Modules\Pharmacy\Models\PharmacyStoreNeededDocument;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreTag;
use Modules\Pharmacy\Models\PharmacyStoreTiming;

/**
 * @group Pharmacy-Admin-Stores
 *
 * Manage pharmacy store branches in the admin panel.
 */
class StoreController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/stores/index', ['app_for' => env('APP_FOR'), 'queue' => null]);
    }

    public function pendingIndex(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/stores/index', ['app_for' => env('APP_FOR'), 'queue' => 'pending']);
    }

    public function approvedIndex(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/stores/index', ['app_for' => env('APP_FOR'), 'queue' => 'approved']);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('pharmacy-delivery/admin/stores/create', $this->formOptions($request->integer('owner_id') ?: null));
    }

    public function edit(int $id): Response
    {
        $store = PharmacyStore::with(['timings', 'tags'])->findOrFail($id);
        $store->opening_hours = $this->formatOpeningHours($store);
        $store->tag_ids = $store->tags->pluck('id');

        return Inertia::render('pharmacy-delivery/admin/stores/create', array_merge($this->formOptions($store->user_id), ['store' => $store]));
    }

    public function list(Request $request): JsonResponse
    {
        $query = PharmacyStore::query()->with(['user', 'serviceLocation', 'zone'])->orderByDesc('created_at');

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

        if ($request->input('queue') === 'pending') {
            $query->where('approve', false)->where('status', '!=', 'suspended');
        } elseif ($request->input('queue') === 'approved') {
            $query->where('approve', true);
        } elseif ($request->filled('approve')) {
            $query->where('approve', (int) $request->input('approve') === 1);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json(['results' => $results->items(), 'paginator' => $results]);
    }

    public function zones(Request $request): JsonResponse
    {
        $request->validate(['service_location_id' => 'required|uuid|exists:service_locations,id']);

        $zones = Zone::query()
            ->where('active', true)
            ->where('service_location_id', $request->input('service_location_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'service_location_id']);

        return response()->json(['zones' => $zones]);
    }

    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validateStore($request);
        $openingHours = $validated['opening_hours'];
        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['opening_hours'], $validated['tag_ids']);

        $store = PharmacyStore::create($validated);

        if ($request->hasFile('logo')) {
            $store->logo = $this->storeImage($request->file('logo'), 'logo');
        }
        if ($request->hasFile('banner')) {
            $store->banner = $this->storeImage($request->file('banner'), 'banner');
        }
        $store->save();

        $this->syncOpeningHours($store, $openingHours);
        $store->tags()->sync($tagIds);

        return response()->json(['successMessage' => 'Pharmacy branch created successfully.', 'store' => $store->load(['user', 'serviceLocation', 'zone', 'timings', 'tags'])], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = PharmacyStore::findOrFail($id);
        $validated = $this->validateStore($request, $store->id);
        $openingHours = $validated['opening_hours'];
        $tagIds = $validated['tag_ids'] ?? [];
        unset($validated['opening_hours'], $validated['tag_ids']);

        if ($request->hasFile('logo')) {
            $validated['logo'] = $this->storeImage($request->file('logo'), 'logo');
        }
        if ($request->hasFile('banner')) {
            $validated['banner'] = $this->storeImage($request->file('banner'), 'banner');
        }

        $store->update($validated);
        $this->syncOpeningHours($store, $openingHours);
        $store->tags()->sync($tagIds);

        return response()->json(['successMessage' => 'Pharmacy branch updated successfully.', 'store' => $store->fresh(['user', 'serviceLocation', 'zone', 'timings', 'tags'])], 201);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:pharmacy_stores,id',
            'field' => 'required|string|in:active,approve,is_open,suspend',
            'status' => 'required_if:field,active,approve,is_open|boolean',
        ]);

        $store = PharmacyStore::findOrFail($validated['id']);

        if ($validated['field'] === 'suspend') {
            $store->update(['status' => 'suspended', 'active' => false, 'approve' => false, 'is_open' => false]);

            return response()->json(['successMessage' => 'Pharmacy branch suspended successfully.']);
        }

        if ($validated['field'] === 'approve' && $validated['status']) {
            $owner = PharmacyStoreOwner::query()->where('user_id', $store->user_id)->first();
            if (! $owner?->approve) {
                return response()->json(['alertMessage' => 'Store owner must be approved before approving this branch.'], 422);
            }
            if (! $this->storeRequiredDocumentsApproved($store)) {
                return response()->json(['alertMessage' => 'All required branch documents must be uploaded and approved first.'], 422);
            }
        }

        $store->{$validated['field']} = $validated['status'];

        if ($validated['field'] === 'approve') {
            $store->status = $validated['status'] ? 'approved' : 'pending';

            // The store portal only unlocks Orders/POS/Dashboard once approve AND active
            // are both true, but "Active" has no separate admin control — approving a
            // branch is the only signal an admin gives, so it must also activate it.
            if ($validated['status']) {
                $store->active = true;
            }
        }

        $store->save();

        return response()->json(['successMessage' => 'Pharmacy branch status updated successfully.']);
    }

    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        PharmacyStore::findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Pharmacy branch deleted successfully.']);
    }

    private function storeRequiredDocumentsApproved(PharmacyStore $store): bool
    {
        $requiredIds = PharmacyStoreNeededDocument::query()
            ->where('active', true)
            ->where('is_required', true)
            ->pluck('id');

        if ($requiredIds->isEmpty()) {
            return true;
        }

        $approvedCount = PharmacyStoreDocument::query()
            ->where('store_id', $store->id)
            ->whereIn('document_id', $requiredIds)
            ->where('document_status', DriverDocumentStatus::UPLOADED_AND_APPROVED)
            ->count();

        return $approvedCount === $requiredIds->count();
    }

    private function formOptions(?int $ownerUserId = null): array
    {
        $owners = PharmacyStoreOwner::with('user')->orderBy('company_name')->get()->map(fn (PharmacyStoreOwner $owner) => [
            'id' => $owner->user_id,
            'label' => trim(($owner->company_name ?: $owner->user?->name).' ('.$owner->user?->mobile.')'),
        ]);

        $serviceLocations = function_exists('get_user_locations') ? get_user_locations(auth()->user()) : ServiceLocation::active()->get();

        $tags = PharmacyStoreTag::where('active', true)->orderBy('sort_order')->get(['id', 'name']);

        return [
            'owners' => $owners,
            'serviceLocations' => $serviceLocations,
            'selectedOwnerId' => $ownerUserId,
            'tags' => $tags,
            'googleMapKey' => get_map_settings('google_map_key'),
            'app_for' => env('APP_FOR'),
        ];
    }

    private function validateStore(Request $request, ?int $storeId = null): array
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'name' => 'required|string|max:255',
            'branch_code' => 'nullable|string|max:50',
            'service_location_id' => 'required|uuid|exists:service_locations,id',
            'zone_id' => 'nullable|uuid|exists:zones,id',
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
            'preparation_time_mins' => 'nullable|integer|min:1',
            'auto_accept_orders' => 'nullable|boolean',
            'is_open' => 'nullable|boolean',
            'admin_commission' => 'nullable|numeric|min:0',
            'commission_type' => 'nullable|string|in:1,0,percent,fixed,flat',
            'opening_hours' => 'required|array|size:7',
            'opening_hours.*.day_of_week' => 'required|integer|between:0,6',
            'opening_hours.*.is_closed' => 'nullable|boolean',
            'opening_hours.*.opens_at' => 'nullable|date_format:H:i',
            'opening_hours.*.closes_at' => 'nullable|date_format:H:i',
            'logo' => 'nullable|image|max:2048',
            'banner' => 'nullable|image|max:4096',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'integer|exists:pharmacy_store_tags,id',
        ]);

        $validated['slug'] = PharmacyStore::uniqueSlug($validated['name'], $storeId);
        $validated['auto_accept_orders'] = filter_var($request->input('auto_accept_orders', false), FILTER_VALIDATE_BOOLEAN);
        $validated['is_open'] = filter_var($request->input('is_open', true), FILTER_VALIDATE_BOOLEAN);
        $validated['admin_commission'] = $request->filled('admin_commission') ? (float) $request->input('admin_commission') : null;
        $validated['commission_type'] = $request->filled('commission_type') ? (string) $request->input('commission_type') : null;

        if (! $storeId) {
            $validated['approve'] = false;
            $validated['active'] = false;
            $validated['status'] = 'pending';
        }

        return $validated;
    }

    private function storeImage($file, string $prefix): string
    {
        $filename = $prefix.'_'.Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/pharmacy/stores', $filename, 'local');

        return $filename;
    }

    private function formatOpeningHours(PharmacyStore $store): array
    {
        if ($store->timings->isEmpty()) {
            return PharmacyStoreTiming::defaultWeek();
        }

        return $store->timings->sortBy('day_of_week')->map(fn (PharmacyStoreTiming $timing) => [
            'day_of_week' => $timing->day_of_week,
            'opens_at' => $timing->opens_at ? substr((string) $timing->opens_at, 0, 5) : null,
            'closes_at' => $timing->closes_at ? substr((string) $timing->closes_at, 0, 5) : null,
            'is_closed' => $timing->is_closed,
        ])->values()->all();
    }

    private function syncOpeningHours(PharmacyStore $store, array $openingHours): void
    {
        $store->timings()->delete();

        foreach ($openingHours as $day) {
            $isClosed = filter_var($day['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);

            PharmacyStoreTiming::create([
                'pharmacy_store_id' => $store->id,
                'day_of_week' => (int) $day['day_of_week'],
                'opens_at' => $isClosed ? null : ($day['opens_at'] ?? null),
                'closes_at' => $isClosed ? null : ($day['closes_at'] ?? null),
                'is_closed' => $isClosed,
            ]);
        }
    }
}
