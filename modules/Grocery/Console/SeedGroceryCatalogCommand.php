<?php

namespace Modules\Grocery\Console;

use App\Base\Constants\Auth\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Grocery\Models\GroceryBanner;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStoreOwner;
use Modules\Grocery\Models\GroceryStoreTiming;

/**
 * @group Grocery-Command-Seed-Catalog
 *
 * Dev/demo: create one approved, active grocery store owner with a small cluster
 * of demo branches (each with its own starter category/product catalog) around a
 * configurable base location, so the customer/driver/store apps have several
 * stores to browse, sort, and filter end to end — mirrors
 * FoodDelivery's `food-delivery:seed-catalog` (grid placement, --lat/--lng/
 * --city/--address/--radius overrides, --fresh) at a smaller scale appropriate
 * for grocery's simpler catalog shape.
 *
 * Category/item/store/banner images are real assets supplied under
 * `Database/Seeders/data/grocrery/{categories,items/<category>,grocery-store,banners}`
 * and are copied into the `local` disk (`storage/app/public/uploads/grocery/...`,
 * served via the `public/storage` symlink) the first time this command runs — the
 * same disk every other Grocery upload-handling controller already uses
 * (`Storage::disk('local')`), not the `public` disk (a separate one in this
 * project rooted at `public_path()` directly, which isn't what
 * `getImageUrlAttribute()`'s `asset('storage/...')` URLs resolve to — see the
 * matching lesson recorded for the Pharmacy seeder). Re-running this command is a
 * no-op copy (checks `Storage::exists()` first).
 */
class SeedGroceryCatalogCommand extends Command
{
    private const DEMO_BRANCH_PREFIX = 'GDEMO-';

    private const ASSET_BASE = __DIR__.'/../Database/Seeders/data/grocrery';

    /** 10 real store photos available; cycled by index. */
    private const STORE_IMAGES = [
        'store1.png', 'store2.png', 'store3.png', 'store4.png', 'store5.png',
        'store6.png', 'store7.png', 'store8.png', 'store9.png', 'store10.png',
    ];

    /**
     * Store name pool, cycled (with a numeric suffix past the first lap) when
     * --count exceeds the list length.
     */
    private const STORE_NAMES = [
        'Fresh Mart',
        'Green Basket',
        'Daily Needs Grocery',
        'QuickBuy Grocers',
        'Neighborhood Grocery',
        'Sunrise Supermarket',
        'City Grocers',
        'Value Basket',
    ];

    /**
     * Real category catalog: display name => [image filename under data/grocrery/categories,
     * items folder name under data/grocrery/items, item list]. Each item is
     * [file, name, price, unit_of_measure, unit_value].
     */
    private const CATEGORIES = [
        'Fruits & Vegetables' => [
            'image' => 'Fruits&vegetables.png',
            'folder' => 'fruits & vegetables',
            'items' => [
                ['pomegrate.png', 'Pomegranate', 180, 'kg', 1],
                ['potato.png', 'Potato', 25, 'kg', 1],
                ['Onion.png', 'Onion', 35, 'kg', 1],
                ['Tomato.png', 'Tomato', 30, 'kg', 1],
                ['orange.png', 'Orange', 90, 'kg', 1],
                ['Apple.png', 'Apple', 160, 'kg', 1],
                ['brocolli.png', 'Broccoli', 70, 'pcs', 1],
                ['Brinjal.png', 'Brinjal (Eggplant)', 40, 'kg', 1],
                ['strawberry.png', 'Strawberry', 120, 'pcs', 1],
                ['Bananna.png', 'Banana', 40, 'kg', 1],
            ],
        ],
        'Dairy & Eggs' => [
            'image' => 'Diary and egg.png',
            'folder' => 'dairy and eggs',
            'items' => [
                ['yogurt.png', 'Yogurt', 45, 'pcs', 1],
                ['Milk.png', 'Milk', 60, 'l', 1],
                ['butter-milk.png', 'Buttermilk', 25, 'pcs', 1],
                ['butter.png', 'Butter', 55, 'pcs', 1],
                ['cheese.png', 'Cheese', 120, 'pcs', 1],
                ['egg.png', 'Eggs (12 pack)', 90, 'pack', 12],
            ],
        ],
        'Rice & Flours' => [
            'image' => 'rice & flours.png',
            'folder' => 'rice&flour',
            'items' => [
                ['oats.png', 'Oats', 120, 'kg', 1],
                ['basmati-rice.png', 'Basmati Rice', 450, 'kg', 5],
                ['ragi-flour.png', 'Ragi Flour', 70, 'kg', 1],
                ['wheat-flour.png', 'Wheat Flour', 250, 'kg', 5],
                ['Brown-rice.png', 'Brown Rice', 110, 'kg', 1],
            ],
        ],
        'Dal & Lentils' => [
            'image' => 'dall.png',
            'folder' => 'dall',
            'items' => [
                ['moong-dal.png', 'Moong Dal', 140, 'kg', 1],
                ['channa-dal.png', 'Chana Dal', 110, 'kg', 1],
                ['horse-gram.png', 'Horse Gram', 100, 'kg', 1],
                ['green-gram.png', 'Green Gram (Whole Moong)', 130, 'kg', 1],
                ['Urad-dal.png', 'Urad Dal', 150, 'kg', 1],
            ],
        ],
        'Spices & Masala' => [
            'image' => 'spices & masala.png',
            'folder' => 'Spices & Masala',
            'items' => [
                ['tumeric.png', 'Turmeric Powder', 40, 'pcs', 1],
                ['mutton-masala.png', 'Mutton Masala', 55, 'pcs', 1],
                ['chilli-powder.png', 'Chilli Powder', 45, 'pcs', 1],
                ['black-pepper.png', 'Black Pepper', 90, 'pcs', 1],
                ['chicken-masala.png', 'Chicken Masala', 55, 'pcs', 1],
            ],
        ],
        'Cooking Essentials' => [
            'image' => 'cooking-essentials.png',
            'folder' => 'cooking-essentials',
            'items' => [
                ['ghee.png', 'Ghee', 320, 'pcs', 1],
                ['salt.png', 'Salt', 25, 'kg', 1],
                ['sunflower-oil.png', 'Sunflower Oil', 150, 'l', 1],
                ['brown-sugar.png', 'Brown Sugar', 65, 'kg', 1],
                ['groundnut-oil.png', 'Groundnut Oil', 190, 'l', 1],
            ],
        ],
        'Beverages' => [
            'image' => 'beverages.png',
            'folder' => 'beverages',
            'items' => [
                ['drizzl.png', 'Drizzle Energy Drink', 45, 'pcs', 1],
                ['coca-cola.png', 'Coca-Cola', 40, 'pcs', 1],
                ['coconut-cola.png', 'Coconut Water Drink', 35, 'pcs', 1],
                ['milk-shake.png', 'Milkshake', 40, 'pcs', 1],
                ['lime-soda.png', 'Lime Soda', 30, 'pcs', 1],
                ['fruit-juice.png', 'Fruit Juice', 110, 'pcs', 1],
            ],
        ],
        'Snacks & Biscuits' => [
            'image' => 'snacks & biscuits.png',
            'folder' => 'snacks',
            'items' => [
                ['bingo-mad-angles.png', 'Bingo Mad Angles', 20, 'pcs', 1],
                ['potato-chips.png', 'Potato Chips', 20, 'pcs', 1],
                ['cookies.png', 'Cookies', 50, 'pcs', 1],
                ['50-50biscuits.png', '50-50 Biscuits', 30, 'pcs', 1],
                ['cream-biscuits.png', 'Cream Biscuits', 25, 'pcs', 1],
            ],
        ],
        'Meat & Seafood' => [
            'image' => 'meats.png',
            'folder' => 'meats',
            'items' => [
                ['mutton.png', 'Mutton', 750, 'kg', 1],
                ['chicken.png', 'Chicken', 220, 'kg', 1],
                ['prawn.png', 'Prawns', 550, 'kg', 1],
                ['crab.png', 'Crab', 480, 'kg', 1],
                ['fish.png', 'Fish', 350, 'kg', 1],
            ],
        ],
        'Detergents & Cleaning' => [
            'image' => 'detergents.png',
            'folder' => 'Detergents',
            'items' => [
                ['vim-soap.png', 'Dishwash Bar', 20, 'pcs', 1],
                ['lizol.png', 'Floor Cleaner', 180, 'pcs', 1],
                ['vim-liquid.png', 'Dishwash Liquid', 130, 'pcs', 1],
                ['surf-excel-soap.png', 'Detergent Soap', 25, 'pcs', 1],
                ['airel-liquid.png', 'Laundry Liquid Detergent', 210, 'pcs', 1],
            ],
        ],
        'Personal Care' => [
            'image' => 'personal-care.png',
            'folder' => 'personal-care',
            'items' => [
                ['hand-wash.png', 'Hand Wash', 90, 'pcs', 1],
                ['tooth-brush.png', 'Toothbrush', 45, 'pcs', 1],
                ['face-wash.png', 'Face Wash', 150, 'pcs', 1],
                ['Paste.png', 'Toothpaste', 95, 'pcs', 1],
                ['shampoo.png', 'Shampoo', 180, 'pcs', 1],
            ],
        ],
    ];

    /** 6 real banner photos available, themed to a subset of the categories above. */
    private const BANNERS = [
        ['fruits-vegetables.png', 'Fresh fruits & vegetables, delivered daily'],
        ['beverages.png', 'Chill out — beverages up to 15% off'],
        ['meat.png', 'Farm-fresh meat & seafood'],
        ['spices-masala.png', 'Spice up your kitchen'],
        ['rice-grains.png', 'Stock up on rice & grains'],
        ['cooking-essentials.png', 'Cooking essentials for every recipe'],
    ];

    protected $signature = 'grocery:seed-catalog
                            {--email=demo-grocery@example.com : Demo store owner email}
                            {--count=5 : Number of demo grocery stores to create}
                            {--lat= : Base latitude for the demo store cluster}
                            {--lng= : Base longitude for the demo store cluster}
                            {--city= : City name for demo stores}
                            {--address= : Address prefix for demo stores}
                            {--radius= : Delivery radius in km for demo stores (default: 15)}
                            {--fresh : Delete previously seeded GDEMO-* stores before seeding}';

    protected $description = 'Seed a cluster of demo approved grocery stores with categories, products, and images';

    public function handle(): int
    {
        $base = $this->resolveBaseLocation();
        $email = (string) $this->option('email');
        $count = max(1, (int) $this->option('count'));

        if ($this->option('fresh')) {
            $this->purgeDemoCatalog();
        }

        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $user = User::create([
                'name' => 'Demo Grocery Owner',
                'email' => $email,
                'mobile' => '9999900000',
                'password' => bcrypt('password'),
                'active' => true,
            ]);
        }

        // The store-portal login (AuthController::loginOwner) requires this role —
        // without it the demo owner can never log into the store app/API.
        if (! $user->hasRole(Role::STORE_OWNER)) {
            $user->attachRole(Role::STORE_OWNER);
        }

        GroceryStoreOwner::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['company_name' => 'Demo Grocery Co', 'approve' => true, 'active' => true, 'status' => 'approved']
        );

        $stores = [];
        for ($index = 0; $index < $count; $index++) {
            $stores[] = $this->seedStore($user->id, $index, $base);
        }

        $bannerCount = $this->seedBanners();

        $this->info("Seeded {$count} demo grocery store(s) near {$base['city']} ({$base['latitude']}, {$base['longitude']}).");
        $this->line('Stores: '.collect($stores)->pluck('name')->implode(', '));
        $this->line("Banners seeded: {$bannerCount}");
        $this->line("Owner login: {$email} / password");

        return self::SUCCESS;
    }

    /**
     * @param  array{latitude: float, longitude: float, city: string, address_prefix: string, delivery_radius_km: float}  $base
     */
    private function seedStore(int $userId, int $index, array $base): GroceryStore
    {
        $branchCode = self::DEMO_BRANCH_PREFIX.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
        $name = self::STORE_NAMES[$index % count(self::STORE_NAMES)];
        if ($index >= count(self::STORE_NAMES)) {
            $name .= ' #'.(intdiv($index, count(self::STORE_NAMES)) + 1);
        }

        $storeImageFile = self::STORE_IMAGES[$index % count(self::STORE_IMAGES)];
        $logo = $this->ensureAsset("grocery-store/{$storeImageFile}", 'stores', $storeImageFile);

        $coordinates = $this->coordinatesForIndex($index, $base);
        $existing = GroceryStore::withTrashed()->where('branch_code', $branchCode)->first();

        $store = GroceryStore::query()->updateOrCreate(
            ['branch_code' => $branchCode],
            [
                'user_id' => $userId,
                'name' => $name,
                'slug' => $existing?->slug ?? GroceryStore::uniqueSlug($name),
                'description' => 'Fresh groceries, delivered fast.',
                'logo' => $logo,
                'banner' => $logo,
                'address' => "{$base['address_prefix']}, {$base['city']}",
                'city' => $base['city'],
                'latitude' => $coordinates['latitude'],
                'longitude' => $coordinates['longitude'],
                'delivery_radius_km' => $base['delivery_radius_km'],
                'minimum_order_value' => 100,
                'preparation_time_mins' => 20,
                'approve' => true,
                'active' => true,
                'is_open' => true,
                'status' => 'approved',
            ]
        );

        foreach (GroceryStoreTiming::demoWeek() as $day) {
            GroceryStoreTiming::query()->updateOrCreate(
                ['grocery_store_id' => $store->id, 'day_of_week' => $day['day_of_week']],
                $day
            );
        }

        $this->seedCatalog($store);

        return $store;
    }

    private function seedCatalog(GroceryStore $store): void
    {
        $sort = 0;
        foreach (self::CATEGORIES as $categoryName => $definition) {
            $categoryImage = $this->ensureAsset("categories/{$definition['image']}", 'categories', $definition['image']);

            $category = GroceryCategory::query()->updateOrCreate(
                ['grocery_store_id' => $store->id, 'name' => $categoryName],
                ['image' => $categoryImage, 'sort_order' => $sort++, 'active' => true]
            );

            $productSort = 0;
            foreach ($definition['items'] as [$file, $name, $price, $unitOfMeasure, $unitValue]) {
                $productImage = $this->ensureAsset("items/{$definition['folder']}/{$file}", 'products', $file);

                GroceryProduct::query()->updateOrCreate(
                    ['grocery_store_id' => $store->id, 'sku' => Str::slug($categoryName.'-'.$name)],
                    [
                        'grocery_category_id' => $category->id,
                        'name' => $name,
                        'image' => $productImage,
                        'unit_of_measure' => $unitOfMeasure,
                        'unit_value' => $unitValue,
                        'price' => $price,
                        'stock_qty' => 100,
                        'is_available' => true,
                        'active' => true,
                        'sort_order' => $productSort++,
                    ]
                );
            }
        }
    }

    /** Seed the (platform-wide, not per-store) home-screen banners. Returns the count seeded. */
    private function seedBanners(): int
    {
        $sort = 0;
        foreach (self::BANNERS as [$file, $title]) {
            $image = $this->ensureAsset("banners/{$file}", 'banners', $file);

            GroceryBanner::query()->updateOrCreate(
                ['title' => $title],
                ['image' => $image, 'link_type' => 'none', 'sort_order' => $sort++, 'active' => true]
            );
        }

        return count(self::BANNERS);
    }

    /**
     * Copy a supplied seed asset into the public disk if it isn't already there.
     * Returns the stored filename (usable directly in a model's `image`/`logo` column),
     * or null if the source file is missing (e.g. a partial `data/grocrery` checkout).
     */
    private function ensureAsset(string $relativeSourcePath, string $targetSubdir, string $filename): ?string
    {
        $source = self::ASSET_BASE.'/'.$relativeSourcePath;

        if (! is_file($source)) {
            $this->warn("Seed asset missing, skipping image: {$relativeSourcePath}");

            return null;
        }

        $disk = Storage::disk('local');
        $targetPath = "uploads/grocery/{$targetSubdir}/{$filename}";

        if (! $disk->exists($targetPath)) {
            $disk->put($targetPath, file_get_contents($source));
        }

        return $filename;
    }

    /**
     * @return array{latitude: float, longitude: float, city: string, address_prefix: string, delivery_radius_km: float}
     */
    private function resolveBaseLocation(): array
    {
        $base = [
            'latitude' => (float) (config('grocery.demo_catalog.base_latitude') ?: 12.9716),
            'longitude' => (float) (config('grocery.demo_catalog.base_longitude') ?: 77.5946),
            'city' => config('grocery.demo_catalog.base_city') ?: 'Bengaluru',
            'address_prefix' => config('grocery.demo_catalog.base_address_prefix') ?: 'MG Road',
            'delivery_radius_km' => (float) (config('grocery.demo_catalog.delivery_radius_km') ?: 15),
        ];

        if ($this->option('lat') !== null && $this->option('lng') !== null) {
            $base['latitude'] = (float) $this->option('lat');
            $base['longitude'] = (float) $this->option('lng');
        }

        if ($this->option('city') !== null) {
            $base['city'] = (string) $this->option('city');
        }

        if ($this->option('address') !== null) {
            $base['address_prefix'] = (string) $this->option('address');
        }

        if ($this->option('radius') !== null) {
            $base['delivery_radius_km'] = (float) $this->option('radius');
        }

        return $base;
    }

    /**
     * Lay demo stores out on a small grid around the base point (~0.55km spacing),
     * the same approach FoodDeliveryCatalogDemoSeeder uses for its restaurants.
     *
     * @param  array{latitude: float, longitude: float}  $base
     * @return array{latitude: float, longitude: float}
     */
    private function coordinatesForIndex(int $index, array $base): array
    {
        $columns = 3;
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

    private function purgeDemoCatalog(): void
    {
        $storeIds = GroceryStore::withTrashed()
            ->where('branch_code', 'like', self::DEMO_BRANCH_PREFIX.'%')
            ->pluck('id');

        if ($storeIds->isEmpty()) {
            return;
        }

        try {
            GroceryStore::query()->whereIn('id', $storeIds)->forceDelete();
            $this->line("Purged {$storeIds->count()} previously seeded demo store(s).");
        } catch (\Illuminate\Database\QueryException $e) {
            // A demo store with real order history (products referenced by
            // grocery_order_items, ON DELETE RESTRICT) can't be force-deleted —
            // leave it in place rather than lose order data.
            $this->warn('Could not purge one or more previously seeded stores because they have order history; leaving them in place.');
        }
    }
}
