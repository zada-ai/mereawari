<?php

namespace Modules\FoodDelivery\Database\Seeders;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Models\Admin\ServiceLocation;
use App\Models\Admin\Zone;
use App\Models\Country;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\FoodDelivery\Models\Cuisine;
use Modules\FoodDelivery\Models\FoodPromoCode;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOffer;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Models\MenuItemAddon;
use Modules\FoodDelivery\Models\MenuItemVariantGroup;
use Modules\FoodDelivery\Models\MenuItemVariantOption;
use Modules\FoodDelivery\Models\StoreTiming;
use Modules\FoodDelivery\Support\FoodDemoImagePool;

class FoodDeliveryCatalogDemoSeeder extends Seeder
{
    private const DEMO_BRANCH_PREFIX = 'FDEMO-';

    public const DEMO_OWNER_EMAIL = 'store@demo.com';

    private FoodDemoImagePool $images;

    /** @var array<string, mixed> */
    private array $catalog = [];

    /** @var array<string, mixed> */
    private array $baseLocationOverride = [];

    public function __construct(?string $imagesPath = null)
    {
        $path = $imagesPath ?: env('FOOD_DEMO_IMAGES_PATH');

        if (! $path) {
            $default = $this->moduleBasePath('Database/Seeders/data/food-demo-images');
            $path = is_dir($default) ? $default : null;
        }
// dd($path);
        $this->images = new FoodDemoImagePool($path);
    }

    /**
     * @param  array{latitude?: float|string, longitude?: float|string, city?: string, address_prefix?: string, delivery_radius_km?: float|int|string}  $override
     */
    public function setBaseLocationOverride(array $override): void
    {
        $this->baseLocationOverride = array_filter($override, fn ($value) => $value !== null && $value !== '');
    }

    public function run(bool $fresh = false, int $storeCount = 0): void
    {
        $this->catalog = $this->loadCatalog();

        if ($fresh) {
            $this->purgeDemoCatalog();
        }

        $referenceStore = FoodStore::query()->whereNotNull('latitude')->first();
        $serviceLocationId = $referenceStore?->service_location_id ?? ServiceLocation::query()->value('id');
        $zoneId = $referenceStore?->zone_id ?? Zone::query()->value('id');
        $countryId = (int) (Country::active()->value('id') ?? 1);

        $owner = $this->resolveDemoOwner($countryId);

        $cuisineMap = $this->seedCuisines();
        $base = $this->resolveBaseLocation();
        $restaurants = $this->buildRestaurantList($storeCount);
        $deliveryRadius = (float) ($base['delivery_radius_km'] ?? 15);

        foreach ($restaurants as $index => $restaurantData) {
            $branchCode = self::DEMO_BRANCH_PREFIX.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);

            if ($this->demoStoreExists($branchCode)) {
                continue;
            }

            $coordinates = $this->coordinatesForIndex($index, $base);
            $storeName = $restaurantData['name'];

            $store = FoodStore::create([
                'user_id' => $owner->user_id,
                'service_location_id' => $serviceLocationId,
                'zone_id' => $zoneId,
                'name' => $storeName,
                'branch_code' => $branchCode,
                'description' => $restaurantData['description'] ?? null,
                'logo' => $this->images->nextStoreLogo(),
                'banner' => $this->images->nextStoreBanner(),
                'phone' => '98'.str_pad((string) (10000000 + $index), 8, '0', STR_PAD_LEFT),
                'email' => 'fdemo-'.($index + 1).'@food-demo.local',
                'address' => ($base['address_prefix'] ?? 'City').', '.($base['city'] ?? 'Coimbatore'),
                'landmark' => 'Near demo food court',
                'latitude' => $coordinates['latitude'],
                'longitude' => $coordinates['longitude'],
                'city' => $base['city'] ?? 'Bengaluru',
                'is_veg_only' => (bool) ($restaurantData['is_veg_only'] ?? false),
                'delivery_radius_km' => $deliveryRadius,
                'minimum_order_value' => $restaurantData['minimum_order_value'] ?? 149,
                'delivery_fee_type' => 'flat',
                'delivery_fee_flat' => 29,
                'preparation_time_mins' => 25 + ($index % 4) * 5,
                'approve' => true,
                'active' => true,
                'is_open' => true,
                'status' => 'approved',
                'rating' => $restaurantData['rating'] ?? 4.2,
            ]);

            $cuisineIds = collect($restaurantData['cuisines'] ?? [])
                ->map(fn (string $name) => $cuisineMap[$name] ?? null)
                ->filter()
                ->values()
                ->all();

            if ($cuisineIds !== []) {
                $store->cuisines()->sync($cuisineIds);
            }

            $this->seedTimings($store);
            $this->seedMenu($store, $storeName);
            $this->seedOffer($store, $index);
        }
    }

    public function imageSummary(): array
    {
        return $this->images->summary();
    }

    /**
     * Move existing FDEMO-* restaurants to the configured base location grid.
     */
    public function relocateDemoStores(?array $base = null): int
    {
        $this->catalog = $this->catalog !== [] ? $this->catalog : $this->loadCatalog();
        $base ??= $this->resolveBaseLocation();
        $deliveryRadius = (float) ($base['delivery_radius_km'] ?? 15);

        $stores = FoodStore::query()
            ->where('branch_code', 'like', self::DEMO_BRANCH_PREFIX.'%')
            ->orderBy('branch_code')
            ->get();

        foreach ($stores as $index => $store) {
            $coordinates = $this->coordinatesForIndex($index, $base);

            $store->update([
                'latitude' => $coordinates['latitude'],
                'longitude' => $coordinates['longitude'],
                'city' => $base['city'] ?? $store->city,
                'address' => ($base['address_prefix'] ?? 'City').', '.($base['city'] ?? 'Bengaluru'),
                'delivery_radius_km' => $deliveryRadius,
            ]);

            $this->syncDemoTimings($store);
        }

        return $stores->count();
    }

    /**
     * @return array{latitude: float, longitude: float, city: string, address_prefix: string, delivery_radius_km: float}
     */
    public function resolveBaseLocation(): array
    {
        if ($this->catalog === []) {
            $this->catalog = $this->loadCatalog();
        }

        $fromCatalog = $this->catalog['base_location'] ?? [];
        $fromConfig = config('food-delivery.demo_catalog', []);

        $base = [
            'latitude' => (float) ($fromCatalog['latitude'] ?? 12.9716),
            'longitude' => (float) ($fromCatalog['longitude'] ?? 77.5946),
            'city' => $fromCatalog['city'] ?? 'Bengaluru',
            'address_prefix' => $fromCatalog['address_prefix'] ?? 'City',
            'delivery_radius_km' => (float) (config('food-delivery.demo_catalog.delivery_radius_km') ?: 15),
        ];

        if (! empty($fromConfig['base_latitude']) && ! empty($fromConfig['base_longitude'])) {
            $base['latitude'] = (float) $fromConfig['base_latitude'];
            $base['longitude'] = (float) $fromConfig['base_longitude'];
        }

        if (! empty($fromConfig['base_city'])) {
            $base['city'] = (string) $fromConfig['base_city'];
        }

        if (! empty($fromConfig['base_address_prefix'])) {
            $base['address_prefix'] = (string) $fromConfig['base_address_prefix'];
        }

        if (! empty($this->baseLocationOverride['latitude']) && ! empty($this->baseLocationOverride['longitude'])) {
            $base['latitude'] = (float) $this->baseLocationOverride['latitude'];
            $base['longitude'] = (float) $this->baseLocationOverride['longitude'];
        }

        if (! empty($this->baseLocationOverride['city'])) {
            $base['city'] = (string) $this->baseLocationOverride['city'];
        }

        if (! empty($this->baseLocationOverride['address_prefix'])) {
            $base['address_prefix'] = (string) $this->baseLocationOverride['address_prefix'];
        }

        if (! empty($this->baseLocationOverride['delivery_radius_km'])) {
            $base['delivery_radius_km'] = (float) $this->baseLocationOverride['delivery_radius_km'];
        }

        return $base;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadCatalog(): array
    {
        $path = $this->moduleBasePath('Database/Seeders/data/demo-catalog.json');
        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json)) {
            throw new \RuntimeException('Invalid demo-catalog.json');
        }

        return $json;
    }

    private function purgeDemoCatalog(): void
    {
        $storeIds = FoodStore::withTrashed()
            ->where('branch_code', 'like', self::DEMO_BRANCH_PREFIX.'%')
            ->pluck('id');

        if ($storeIds->isNotEmpty()) {
            FoodStore::query()->whereIn('id', $storeIds)->forceDelete();
        }
    }

    private function demoStoreExists(string $branchCode): bool
    {
        return FoodStore::withTrashed()
            ->where('branch_code', $branchCode)
            ->exists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRestaurantList(int $storeCount = 0): array
    {
        $templates = $this->catalog['restaurants'] ?? [];

        if ($templates === []) {
            throw new \RuntimeException('demo-catalog.json must define at least one restaurant template.');
        }

        $targetCount = $storeCount > 0
            ? $storeCount
            : (int) ($this->catalog['store_count'] ?? count($templates));

        $targetCount = max(1, $targetCount);
        $restaurants = [];

        for ($index = 0; $index < $targetCount; $index++) {
            $template = $templates[$index % count($templates)];
            $restaurant = $template;

            if ($targetCount > count($templates)) {
                $restaurant['name'] = $template['name'].' #'.($index + 1);
            }

            $restaurants[] = $restaurant;
        }

        return $restaurants;
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array{latitude: float, longitude: float}
     */
    private function coordinatesForIndex(int $index, array $base): array
    {
        $columns = 10;
        $stepKm = 0.55;
        $row = intdiv($index, $columns);
        $col = $index % $columns;
        $latKm = ($row - (int) floor($columns / 2)) * $stepKm;
        $lngKm = ($col - (int) floor($columns / 2)) * $stepKm;
        $kmPerDegreeLat = 111.0;
        $kmPerDegreeLng = 111.0 * cos(deg2rad((float) $base['latitude']));

        return [
            'latitude' => round((float) $base['latitude'] + ($latKm / $kmPerDegreeLat), 7),
            'longitude' => round((float) $base['longitude'] + ($lngKm / $kmPerDegreeLng), 7),
        ];
    }

    private function resolveDemoOwner(int $countryId): FoodStoreOwner
    {
        $owner = FoodStoreOwner::query()
            ->whereHas('user', fn ($q) => $q->where('email', self::DEMO_OWNER_EMAIL))
            ->first();

        if ($owner) {
            return $owner;
        }

        return DB::transaction(function () use ($countryId) {
            $user = User::query()->where('email', self::DEMO_OWNER_EMAIL)->first();

            if (! $user) {
                $user = User::create([
                    'name' => 'Food Catalog Demo Owner',
                    'email' => self::DEMO_OWNER_EMAIL,
                    'mobile' => '9090909091',
                    'country' => $countryId,
                    'password' => bcrypt('password'),
                    'active' => true,
                ]);

                $user->attachRole(RoleConstant::STORE_OWNER);
            }

            return FoodStoreOwner::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'company_name' => 'Demo Food Restaurants',
                    'approve' => true,
                    'active' => true,
                    'status' => 'approved',
                ]
            );
        });
    }

    private function moduleBasePath(string $relative = ''): string
    {
        $base = dirname(__DIR__, 2);

        return $relative !== '' ? $base.'/'.$relative : $base;
    }

    /**
     * @return array<string, int>
     */
    private function seedCuisines(): array
    {
        $map = [];

        foreach ($this->catalog['cuisines'] as $row) {
            $cuisine = Cuisine::query()->firstOrCreate(
                ['name' => $row['name']],
                [
                    'image' => $this->images->nextCuisineImage(),
                    'active' => true,
                    'sort_order' => $row['sort_order'] ?? 0,
                ]
            );

            if (! $cuisine->image && $this->images->hasImages()) {
                $cuisine->update(['image' => $this->images->nextCuisineImage()]);
            }

            $map[$row['name']] = $cuisine->id;
        }

        return $map;
    }

    private function seedTimings(FoodStore $store): void
    {
        $this->syncDemoTimings($store);
    }

    private function syncDemoTimings(FoodStore $store): void
    {
        foreach (StoreTiming::demoWeek() as $day) {
            StoreTiming::updateOrCreate(
                [
                    'food_store_id' => $store->id,
                    'day_of_week' => $day['day_of_week'],
                ],
                $day
            );
        }
    }

    private function seedMenu(FoodStore $store, string $restaurantName): void
    {
        $shortName = Str::before($restaurantName, ' ');

        foreach ($this->catalog['category_templates'] as $categoryIndex => $categoryTemplate) {
            $category = MenuCategory::create([
                'food_store_id' => $store->id,
                'name' => $categoryTemplate['name'],
                'sort_order' => $categoryIndex + 1,
                'active' => true,
            ]);

            foreach ($categoryTemplate['items'] as $itemIndex => $itemTemplate) {
                if ($store->is_veg_only && ($itemTemplate['food_type'] ?? 'veg') === 'nonveg') {
                    continue;
                }

                $item = MenuItem::create([
                    'food_menu_category_id' => $category->id,
                    'food_store_id' => $store->id,
                    'name' => $shortName.' '.$itemTemplate['name'],
                    'description' => 'Prepared fresh at '.$restaurantName.'.',
                    'image' => $this->images->nextMenuItemImage(),
                    'base_price' => $itemTemplate['base_price'],
                    'food_type' => $itemTemplate['food_type'] ?? 'veg',
                    'is_available' => true,
                    'preparation_time_mins' => 15 + ($itemIndex % 3) * 5,
                    'sort_order' => $itemIndex + 1,
                    'active' => true,
                    'has_variants' => (bool) ($itemTemplate['has_variants'] ?? false),
                ]);

                if ($item->has_variants) {
                    $this->seedVariants($item);
                }

                if ($itemIndex % 3 === 0) {
                    $this->seedAddons($item);
                }
            }
        }
    }

    private function seedVariants(MenuItem $item): void
    {
        $group = MenuItemVariantGroup::create([
            'food_menu_item_id' => $item->id,
            'name' => 'Size',
            'is_required' => true,
            'sort_order' => 1,
        ]);

        MenuItemVariantOption::insert([
            [
                'food_menu_item_variant_group_id' => $group->id,
                'name' => 'Regular',
                'price' => 0,
                'is_default' => true,
                'active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'food_menu_item_variant_group_id' => $group->id,
                'name' => 'Large',
                'price' => max(30, round($item->base_price * 0.25, -1)),
                'is_default' => false,
                'active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    private function seedAddons(MenuItem $item): void
    {
        MenuItemAddon::insert([
            [
                'food_menu_item_id' => $item->id,
                'name' => 'Extra cheese',
                'price' => 35,
                'food_type' => 'veg',
                'max_quantity' => 2,
                'sort_order' => 1,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'food_menu_item_id' => $item->id,
                'name' => 'Extra dip',
                'price' => 20,
                'food_type' => 'veg',
                'max_quantity' => 3,
                'sort_order' => 2,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    private function seedOffer(FoodStore $store, int $index): void
    {
        $discountValue = 10 + ($index % 3) * 5;
        $minOrder = $store->minimum_order_value ?? 199;
        $code = 'DEMO'.strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $store->branch_code ?: 'OFFER'.$store->id), 0, 6)).$index;

        $promo = FoodPromoCode::firstOrCreate(
            [
                'code' => $code,
                'store_id' => $store->id,
            ],
            [
                'type' => 'percentage',
                'value' => $discountValue,
                'min_order_value' => $minOrder,
                'per_user_limit' => 1,
                'discount_target' => 'order',
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonths(2),
                'active' => true,
            ]
        );

        FoodStoreOffer::updateOrCreate(
            [
                'food_store_id' => $store->id,
                'title' => 'Demo welcome offer',
            ],
            [
                'food_promo_code_id' => $promo->id,
                'description' => 'Use code '.$promo->code.' for a discount on demo orders.',
                'discount_type' => 'percentage',
                'discount_value' => (float) $promo->value,
                'min_order_value' => (float) $promo->min_order_value,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonths(2),
                'active' => true,
            ]
        );
    }
}
