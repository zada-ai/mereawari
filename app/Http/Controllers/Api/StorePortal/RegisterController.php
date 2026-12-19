<?php

namespace App\Http\Controllers\Api\StorePortal;

use App\Base\Constants\Auth\Role;
use App\Http\Controllers\Controller;
use App\Models\Admin\ServiceLocation;
use App\Models\Admin\Zone;
use App\Models\Country;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceStoreTag;
use Modules\FoodDelivery\Models\Cuisine;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStoreOwner;
use Modules\Grocery\Models\GroceryStoreTag;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreTag;

/**
 * @group Store-Portal-Api-Auth
 *
 * Unified vendor/store self-registration API across all 4 merchant verticals
 * (food_delivery, grocery, pharmacy, ecommerce). Mirrors the shared login
 * at POST /api/v1/store-portal/login.
 */
class RegisterController extends Controller
{
    private const VERTICAL_ALIASES = [
        'food' => 'food_delivery',
        'food_delivery' => 'food_delivery',
        'grocery' => 'grocery',
        'pharmacy' => 'pharmacy',
        'ecommerce' => 'ecommerce',
    ];

    private const SELF_REG_SETTING_KEYS = [
        'food_delivery' => 'allow_store_self_registration',
        'grocery' => 'allow_grocery_store_self_registration',
        'pharmacy' => 'allow_pharmacy_store_self_registration',
        'ecommerce' => 'allow_ecommerce_store_self_registration',
    ];

    public static function isVerticalSelfRegistrationEnabled(string $vertical): bool
    {
        $key = self::SELF_REG_SETTING_KEYS[$vertical] ?? null;
        if (! $key || ! function_exists('get_settings')) {
            return true;
        }

        $val = get_settings($key);

        return in_array((string) $val, ['1', 'true', 'on'], true) || $val === true || $val === 1;
    }

    /**
     * Public dropdown options for the mobile & web Vendor Registration form.
     * GET /api/v1/store-portal/register-options
     */
    public function options(): JsonResponse
    {
        $countries = Country::active()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'dial_code']);

        $serviceLocations = ServiceLocation::active()
            ->orderBy('name')
            ->get(['id', 'name', 'country'])
            ->map(function (ServiceLocation $loc) {
                $zones = Zone::query()
                    ->where('active', true)
                    ->where('service_location_id', $loc->id)
                    ->orderBy('name')
                    ->get(['id', 'name']);

                return [
                    'id' => $loc->id,
                    'name' => $loc->name,
                    'country_id' => $loc->country,
                    'zones' => $zones,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'verticals' => [
                ['key' => 'food_delivery', 'label' => 'Food Delivery', 'enabled' => self::isVerticalSelfRegistrationEnabled('food_delivery')],
                ['key' => 'grocery', 'label' => 'Grocery', 'enabled' => self::isVerticalSelfRegistrationEnabled('grocery')],
                ['key' => 'pharmacy', 'label' => 'Pharmacy', 'enabled' => self::isVerticalSelfRegistrationEnabled('pharmacy')],
                ['key' => 'ecommerce', 'label' => 'Ecommerce', 'enabled' => self::isVerticalSelfRegistrationEnabled('ecommerce')],
            ],
            'countries' => $countries,
            'service_locations' => $serviceLocations,
            'food_cuisines' => class_exists(Cuisine::class)
                ? Cuisine::query()->where('active', true)->orderBy('sort_order')->get(['id', 'name'])
                : [],
            'tags' => [
                'grocery' => class_exists(GroceryStoreTag::class)
                    ? GroceryStoreTag::query()->where('active', true)->orderBy('sort_order')->get(['id', 'name'])
                    : [],
                'pharmacy' => class_exists(PharmacyStoreTag::class)
                    ? PharmacyStoreTag::query()->where('active', true)->orderBy('sort_order')->get(['id', 'name'])
                    : [],
                'ecommerce' => class_exists(EcommerceStoreTag::class)
                    ? EcommerceStoreTag::query()->where('active', true)->orderBy('sort_order')->get(['id', 'name'])
                    : [],
            ],
        ]);
    }

    /**
     * Register a new Vendor (Store Owner + initial Store/Branch) for any vertical.
     * POST /api/v1/store-portal/register
     */
    public function register(Request $request): JsonResponse
    {
        $rawVertical = strtolower(trim((string) $request->input('vertical', '')));
        $vertical = self::VERTICAL_ALIASES[$rawVertical] ?? null;

        if (! $vertical) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid vertical. Allowed: food_delivery, grocery, pharmacy, ecommerce.',
                'errors' => ['vertical' => ['Allowed values: food_delivery, grocery, pharmacy, ecommerce.']],
            ], 422);
        }

        if (! self::isVerticalSelfRegistrationEnabled($vertical)) {
            return response()->json([
                'success' => false,
                'message' => 'Store self-registration is currently disabled for this module by administrator.',
            ], 403);
        }

        $validated = $request->validate([
            // Owner account fields
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'mobile' => 'required|string|min:8|max:20',
            'password' => 'required|string|min:6',
            'country' => 'required|integer|exists:countries,id',
            'company_name' => 'nullable|string|max:255',

            // Store / Branch fields
            'store_name' => 'required|string|max:255',
            'address' => 'required|string|max:1000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'service_location_id' => 'nullable|uuid|exists:service_locations,id',
            'zone_id' => 'nullable|uuid|exists:zones,id',
            'city' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'landmark' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'store_phone' => 'nullable|string|max:20',
            'store_email' => 'nullable|email|max:255',
            'delivery_radius_km' => 'nullable|numeric|min:0',
            'minimum_order_value' => 'nullable|numeric|min:0',
            'preparation_time_mins' => 'nullable|integer|min:1',
            'logo' => 'nullable|image|max:2048',
            'banner' => 'nullable|image|max:4096',
            'cuisine_ids' => 'nullable|array',
            'cuisine_ids.*' => 'integer',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'integer',
        ]);

        // Prevent duplicate store owner email / mobile
        if (User::belongsToRole(Role::STORE_OWNER)->where('email', $validated['email'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Email already registered for a store account.',
                'errors' => ['email' => ['Email already registered for a store account.']],
            ], 422);
        }

        if (User::belongsToRole(Role::STORE_OWNER)->where('mobile', $validated['mobile'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Mobile number already registered for a store account.',
                'errors' => ['mobile' => ['Mobile number already registered for a store account.']],
            ], 422);
        }

        // Resolve store location (auto-detect zone + service_location from lat/lng if provided)
        $location = $this->resolveStoreLocation(
            $validated['latitude'] ?? null,
            $validated['longitude'] ?? null,
            $validated['service_location_id'] ?? null,
            $validated['zone_id'] ?? null,
            (int) $validated['country']
        );

        if (! $location['service_location_id']) {
            return response()->json([
                'success' => false,
                'message' => 'No active service location found for this store location/country.',
                'errors' => ['service_location_id' => ['Please select a valid service_location_id or provide coordinates inside an active zone.']],
            ], 422);
        }

        $result = DB::transaction(function () use ($request, $validated, $vertical, $location) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'mobile' => $validated['mobile'],
                'country' => $validated['country'],
                'password' => bcrypt($validated['password']),
                'active' => true,
            ]);

            $user->attachRole(Role::STORE_OWNER);

            [$owner, $store] = $this->createVerticalRecords($vertical, $user, $request, $validated, $location);

            return ['user' => $user, 'owner' => $owner, 'store' => $store];
        });

        return response()->json([
            'success' => true,
            'message' => $result['owner']->approve
                ? 'Vendor registered and approved successfully. You can now log in.'
                : 'Vendor registered successfully. Your account is pending admin approval.',
            'vertical' => $vertical,
            'approval_status' => $result['owner']->status,
            'resolved_location' => $location,
            'owner' => [
                'id' => $result['owner']->id,
                'user_id' => $result['user']->id,
                'name' => $result['user']->name,
                'email' => $result['user']->email,
                'mobile' => $result['user']->mobile,
                'company_name' => $result['owner']->company_name,
                'approve' => (bool) $result['owner']->approve,
                'status' => $result['owner']->status,
            ],
            'store' => [
                'id' => $result['store']->id,
                'name' => $result['store']->name,
                'slug' => $result['store']->slug,
                'service_location_id' => $result['store']->service_location_id,
                'zone_id' => $result['store']->zone_id,
                'address' => $result['store']->address,
                'latitude' => $result['store']->latitude,
                'longitude' => $result['store']->longitude,
                'approve' => (bool) $result['store']->approve,
                'status' => $result['store']->status,
            ],
        ], 201);
    }

    /**
     * Resolve service_location_id and zone_id:
     * 1. Explicit zone_id -> derive service_location_id from that zone.
     * 2. Latitude/Longitude -> ST_Contains against active zones polygons (auto-detect).
     * 3. Explicit service_location_id -> keep as-is.
     * 4. Country fallback -> first active ServiceLocation for owner's country.
     */
    private function resolveStoreLocation(
        $lat,
        $lng,
        ?string $serviceLocationId,
        ?string $zoneId,
        int $countryId
    ): array {
        $autoDetected = false;

        if ($zoneId) {
            $zone = Zone::query()->where('id', $zoneId)->first(['id', 'service_location_id']);
            if ($zone && ! $serviceLocationId) {
                $serviceLocationId = $zone->service_location_id;
            }
        }

        if ((! $zoneId || ! $serviceLocationId) && $lat !== null && $lng !== null) {
            try {
                $pointWkt = sprintf('POINT(%F %F)', (float) $lng, (float) $lat);
                $matchedZone = Zone::query()
                    ->where('active', true)
                    ->whereRaw('ST_Contains(coordinates, ST_GeomFromText(?))', [$pointWkt])
                    ->first(['id', 'service_location_id']);

                if ($matchedZone) {
                    $zoneId = $zoneId ?: $matchedZone->id;
                    $serviceLocationId = $serviceLocationId ?: $matchedZone->service_location_id;
                    $autoDetected = true;
                }
            } catch (\Throwable $e) {
                // Spatial match optional; fall through to explicit/country fallback.
            }
        }

        if (! $serviceLocationId) {
            $serviceLocationId = ServiceLocation::active()
                ->where('country', $countryId)
                ->value('id');
        }

        return [
            'service_location_id' => $serviceLocationId,
            'zone_id' => $zoneId,
            'auto_detected' => $autoDetected,
        ];
    }

    private function createVerticalRecords(
        string $vertical,
        User $user,
        Request $request,
        array $validated,
        array $location
    ): array {
        $commonStore = [
            'user_id' => $user->id,
            'name' => $validated['store_name'],
            'service_location_id' => $location['service_location_id'],
            'zone_id' => $location['zone_id'],
            'address' => $validated['address'],
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'city' => $validated['city'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'description' => $validated['description'] ?? null,
            'minimum_order_value' => $validated['minimum_order_value'] ?? 0,
            'preparation_time_mins' => $validated['preparation_time_mins'] ?? 20,
            'auto_accept_orders' => false,
            'is_open' => true,
            'approve' => false,
            'active' => false,
            'status' => 'pending',
        ];

        $companyName = $validated['company_name'] ?? $validated['store_name'];

        if ($vertical === 'food_delivery') {
            $autoApproveOwner = (int) get_settings('food_auto_approve_store_owner') === 1;
            $autoApproveBranch = $autoApproveOwner || (int) get_settings('food_auto_approve_store_branch') === 1;
            $owner = FoodStoreOwner::create([
                'user_id' => $user->id,
                'company_name' => $companyName,
                'approve' => $autoApproveOwner,
                'active' => true,
                'status' => $autoApproveOwner ? 'approved' : 'pending',
            ]);

            $store = FoodStore::create(array_merge($commonStore, [
                'approve' => $autoApproveBranch,
                'active' => $autoApproveBranch,
                'status' => $autoApproveBranch ? 'approved' : 'pending',
                'slug' => FoodStore::uniqueSlug($validated['store_name']),
                'landmark' => $validated['landmark'] ?? null,
                'phone' => $validated['store_phone'] ?? $validated['mobile'],
                'email' => $validated['store_email'] ?? $validated['email'],
                'delivery_radius_km' => $validated['delivery_radius_km'] ?? 10,
                'delivery_fee_type' => 'flat',
                'delivery_fee_flat' => 0,
            ]));

            $this->saveStoreImages($request, $store, 'uploads/food-delivery/stores');

            if (! empty($validated['cuisine_ids'])) {
                $validIds = Cuisine::whereIn('id', $validated['cuisine_ids'])->pluck('id')->all();
                if ($validIds) {
                    $store->cuisines()->sync($validIds);
                }
            }

            return [$owner, $store];
        }

        if ($vertical === 'grocery') {
            $autoApproveOwner = (int) get_settings('grocery_auto_approve_store_owner') === 1;
            $autoApproveBranch = $autoApproveOwner || (int) get_settings('grocery_auto_approve_store_branch') === 1;
            $owner = GroceryStoreOwner::create([
                'user_id' => $user->id,
                'company_name' => $companyName,
                'approve' => $autoApproveOwner,
                'active' => true,
                'status' => $autoApproveOwner ? 'approved' : 'pending',
            ]);

            $store = GroceryStore::create(array_merge($commonStore, [
                'approve' => $autoApproveBranch,
                'active' => $autoApproveBranch,
                'status' => $autoApproveBranch ? 'approved' : 'pending',
                'slug' => GroceryStore::uniqueSlug($validated['store_name']),
                'delivery_radius_km' => $validated['delivery_radius_km'] ?? 10,
                'delivery_fee_type' => 'flat',
                'delivery_fee_flat' => 0,
            ]));

            $this->saveStoreImages($request, $store, 'uploads/grocery/stores');

            if (! empty($validated['tag_ids'])) {
                $validIds = GroceryStoreTag::whereIn('id', $validated['tag_ids'])->pluck('id')->all();
                if ($validIds) {
                    $store->tags()->sync($validIds);
                }
            }

            return [$owner, $store];
        }

        if ($vertical === 'pharmacy') {
            $autoApproveOwner = (int) get_settings('pharmacy_auto_approve_store_owner') === 1;
            $autoApproveBranch = $autoApproveOwner || (int) get_settings('pharmacy_auto_approve_store_branch') === 1;
            $owner = PharmacyStoreOwner::create([
                'user_id' => $user->id,
                'company_name' => $companyName,
                'approve' => $autoApproveOwner,
                'active' => true,
                'status' => $autoApproveOwner ? 'approved' : 'pending',
            ]);

            $store = PharmacyStore::create(array_merge($commonStore, [
                'approve' => $autoApproveBranch,
                'active' => $autoApproveBranch,
                'status' => $autoApproveBranch ? 'approved' : 'pending',
                'slug' => PharmacyStore::uniqueSlug($validated['store_name']),
                'delivery_radius_km' => $validated['delivery_radius_km'] ?? 10,
                'delivery_fee_type' => 'flat',
                'delivery_fee_flat' => 0,
            ]));

            $this->saveStoreImages($request, $store, 'uploads/pharmacy/stores');

            if (! empty($validated['tag_ids'])) {
                $validIds = PharmacyStoreTag::whereIn('id', $validated['tag_ids'])->pluck('id')->all();
                if ($validIds) {
                    $store->tags()->sync($validIds);
                }
            }

            return [$owner, $store];
        }

        // ecommerce
        $autoApproveOwner = (int) get_settings('ecommerce_auto_approve_store_owner') === 1;
        $autoApproveBranch = $autoApproveOwner || (int) get_settings('ecommerce_auto_approve_store_branch') === 1;
        $owner = EcommerceStoreOwner::create([
            'user_id' => $user->id,
            'company_name' => $companyName,
            'approve' => $autoApproveOwner,
            'active' => true,
            'status' => $autoApproveOwner ? 'approved' : 'pending',
        ]);

        $store = EcommerceStore::create(array_merge($commonStore, [
            'approve' => $autoApproveBranch,
            'active' => $autoApproveBranch,
            'status' => $autoApproveBranch ? 'approved' : 'pending',
            'slug' => EcommerceStore::uniqueSlug($validated['store_name']),
        ]));

        $this->saveStoreImages($request, $store, 'uploads/ecommerce/stores');

        if (! empty($validated['tag_ids'])) {
            $validIds = EcommerceStoreTag::whereIn('id', $validated['tag_ids'])->pluck('id')->all();
            if ($validIds) {
                $store->tags()->sync($validIds);
            }
        }

        return [$owner, $store];
    }

    private function saveStoreImages(Request $request, $store, string $dir): void
    {
        $dirty = false;
        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $filename = 'logo_' . Str::uuid()->toString() . '.' . $file->getClientOriginalExtension();
            $file->storeAs($dir, $filename, 'local');
            $store->logo = $filename;
            $dirty = true;
        }
        if ($request->hasFile('banner')) {
            $file = $request->file('banner');
            $filename = 'banner_' . Str::uuid()->toString() . '.' . $file->getClientOriginalExtension();
            $file->storeAs($dir, $filename, 'local');
            $store->banner = $filename;
            $dirty = true;
        }
        if ($dirty) {
            $store->save();
        }
    }
}
