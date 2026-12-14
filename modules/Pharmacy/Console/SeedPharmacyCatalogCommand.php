<?php

namespace Modules\Pharmacy\Console;

use App\Base\Constants\Auth\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyBanner;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyOrderItem;
use Modules\Pharmacy\Models\PharmacyPrescription;
use Modules\Pharmacy\Models\PharmacyPrescriptionItem;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreTiming;
use Modules\Pharmacy\Services\PharmacyOrderService;

/**
 * @group Pharmacy-Command-Seed-Catalog
 *
 * Dev/demo: create one approved, active pharmacy store owner with a small cluster
 * of demo branches (each with its own starter category/product catalog, including
 * requires_prescription items) around a configurable base location, plus one demo
 * order seeded directly in AwaitingRxVerification with an attached prescription —
 * so the admin Prescriptions page and the Rx-aware Orders page have something real
 * to exercise end to end before the customer checkout API exists. Mirrors
 * FoodDelivery's `food-delivery:seed-catalog` (grid placement, --lat/--lng/
 * --city/--address/--radius overrides, --fresh) at a smaller scale.
 *
 * Category/item/store/banner images are real assets supplied under
 * `Database/Seeders/data/pharmacy/{category,items/<category>,pharmacy-store,banners}`
 * and are copied into the `local` disk (`storage/app/public/uploads/pharmacy/...`,
 * served via the `public/storage` symlink) the first time this command runs — the
 * same disk every other Pharmacy/Grocery/FoodDelivery upload-handling controller
 * already uses (`Storage::disk('local')`), not the `public` disk (which in this
 * project is a separate one rooted at `public_path()` directly and isn't what
 * `getImageUrlAttribute()`'s `asset('storage/...')` URLs resolve to). Re-running
 * this command is a no-op copy (checks `Storage::exists()` first).
 */
class SeedPharmacyCatalogCommand extends Command
{
    private const DEMO_BRANCH_PREFIX = 'PDEMO-';

    private const ASSET_BASE = __DIR__.'/../Database/Seeders/data/pharmacy';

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
        'Wellness Pharmacy',
        'City Health Pharmacy',
        'Daily Care Pharmacy',
        'QuickMeds',
        'Neighborhood Pharmacy',
        'Sunrise Pharmacy',
        'MedPlus Corner',
        'Family Pharmacy',
    ];

    /**
     * Real category catalog: display name => [image filename under data/pharmacy/category,
     * items folder name under data/pharmacy/items, item list]. Each item is
     * [file, name, price, unit_of_measure, unit_value, pack_size].
     */
    private const CATEGORIES = [
        'Pain Relief' => [
            'image' => 'pain-relief.png',
            'folder' => 'pain relief',
            'items' => [
                ['heat-patch.png', 'Heat Patch', 60, 'pcs', 1, '1 pack (5 patches)'],
                ['pain-relief-gel.png', 'Pain Relief Gel', 95, 'pcs', 1, '1 tube (30g)'],
                ['hot & cold pack.png', 'Hot & Cold Pack', 250, 'pcs', 1, '1 unit'],
                ['move-spray.png', 'Pain Relief Spray', 180, 'pcs', 1, '1 bottle (85g)'],
                ['headache-balm.png', 'Headache Balm', 55, 'pcs', 1, '1 bottle (25ml)'],
                ['cold-pack.png', 'Instant Cold Pack', 120, 'pcs', 1, '1 unit'],
            ],
        ],
        'Personal Care' => [
            'image' => 'personal-care.png',
            'folder' => 'personal care',
            'items' => [
                ['sunscreen.png', 'Sunscreen SPF 50', 350, 'pcs', 1, '1 tube (50g)'],
                ['body-lotion.png', 'Body Lotion', 210, 'pcs', 1, '1 bottle (200ml)'],
                ['moisture.png', 'Moisturizing Cream', 180, 'pcs', 1, '1 jar (100g)'],
                ['face-wash.png', 'Face Wash', 150, 'pcs', 1, '1 tube (100g)'],
                ['lip-balm.png', 'Lip Balm', 65, 'pcs', 1, '1 unit'],
            ],
        ],
        'Eye, Ear & Nose Care' => [
            'image' => 'nose-ear-eye-care.png',
            'folder' => 'eye, ear & nose care',
            'items' => [
                ['nose-drop.png', 'Nasal Drops', 45, 'pcs', 1, '1 bottle (10ml)'],
                ['eye-drop.png', 'Eye Drops', 55, 'pcs', 1, '1 bottle (10ml)'],
                ['ear-drop.png', 'Ear Drops', 60, 'pcs', 1, '1 bottle (10ml)'],
                ['buds.png', 'Cotton Buds', 40, 'pcs', 1, '1 pack (100 buds)'],
            ],
        ],
        'First Aid' => [
            'image' => 'first-aid.png',
            'folder' => 'first-aid',
            'items' => [
                ['medical-tape.png', 'Medical Tape', 45, 'pcs', 1, '1 roll'],
                ['cotton.png', 'Cotton Roll', 55, 'pcs', 1, '1 roll (100g)'],
                ['antiseptic-liquid.png', 'Antiseptic Liquid', 85, 'pcs', 1, '1 bottle (100ml)'],
                ['antiseptic-cream.png', 'Antiseptic Cream', 70, 'pcs', 1, '1 tube (20g)'],
                ['band-aid.png', 'Adhesive Bandages', 50, 'pcs', 1, '1 pack (20 strips)'],
                ['hansaplast-crepe-bandage.png', 'Crepe Bandage', 65, 'pcs', 1, '1 roll'],
            ],
        ],
        "Men's Care" => [
            'image' => 'mens-care.png',
            'folder' => "mens's care",
            'items' => [
                ['shaving-foam.png', 'Shaving Foam', 165, 'pcs', 1, '1 can (200g)'],
                ['beard-oil.png', 'Beard Oil', 220, 'pcs', 1, '1 bottle (30ml)'],
                ['body-lotion.png', "Men's Body Lotion", 195, 'pcs', 1, '1 bottle (200ml)'],
                ['electric-trimmer.png', 'Electric Trimmer', 1499, 'pcs', 1, '1 unit'],
                ['men-face-wash.png', "Men's Face Wash", 160, 'pcs', 1, '1 tube (100g)'],
            ],
        ],
        'Oral Care' => [
            'image' => 'oral-care.png',
            'folder' => 'oral care',
            'items' => [
                ['oral-b-paste.png', 'Toothpaste', 95, 'pcs', 1, '1 tube (150g)'],
                ['toothbrush-holder.png', 'Toothbrush Holder', 120, 'pcs', 1, '1 unit'],
                ['tooth-brush.png', 'Toothbrush', 45, 'pcs', 1, '1 unit'],
                ['tounge-cleaner.png', 'Tongue Cleaner', 35, 'pcs', 1, '1 unit'],
                ['mouth-wash.png', 'Mouthwash', 110, 'pcs', 1, '1 bottle (250ml)'],
                ['electric-brush.png', 'Electric Toothbrush', 1299, 'pcs', 1, '1 unit'],
            ],
        ],
        'Vitamins & Supplements' => [
            'image' => 'vitamin-supplements.png',
            'folder' => 'vitamins & supplements',
            'items' => [
                ['vitamic-c.png', 'Vitamin C', 140, 'pack', 30, '30 tablets'],
                ['B-complex-vitamins.png', 'Vitamin B-Complex', 160, 'pack', 30, '30 tablets'],
                ['iron-tablet.png', 'Iron Tablets', 120, 'pack', 30, '30 tablets'],
                ['calcium.png', 'Calcium Tablets', 150, 'pack', 30, '30 tablets'],
                ['multi-vitamin.png', 'Multivitamin', 220, 'pack', 30, '30 tablets'],
            ],
        ],
        'Baby Care' => [
            'image' => 'baby-care.png',
            'folder' => 'baby care',
            'items' => [
                ['baby-swipes.png', 'Baby Wipes', 130, 'pcs', 1, '1 pack (80 wipes)'],
                ['baby-powder.png', 'Baby Powder', 110, 'pcs', 1, '1 bottle (200g)'],
                ['Baby-soap.png', 'Baby Soap', 60, 'pcs', 1, '1 bar (75g)'],
                ['Baby-lotion.png', 'Baby Lotion', 165, 'pcs', 1, '1 bottle (200ml)'],
                ['baby-rash-cream.png', 'Baby Rash Cream', 140, 'pcs', 1, '1 tube (50g)'],
                ['baby-shampoo.png', 'Baby Shampoo', 155, 'pcs', 1, '1 bottle (200ml)'],
            ],
        ],
        'Devices' => [
            'image' => 'devices.png',
            'folder' => 'devices',
            'items' => [
                ['blood-pressure-monitor.png', 'Blood Pressure Monitor', 1899, 'pcs', 1, '1 unit'],
                ['pregnancy-test-kit.png', 'Pregnancy Test Kit', 99, 'pcs', 1, '1 unit'],
                ['thermometer.png', 'Digital Thermometer', 199, 'pcs', 1, '1 unit'],
                ['pulse-oximeter.png', 'Pulse Oximeter', 899, 'pcs', 1, '1 unit'],
                ['weighting-machine.png', 'Weighing Machine', 1250, 'pcs', 1, '1 unit'],
                ['nebulizer.png', 'Nebulizer', 2199, 'pcs', 1, '1 unit'],
            ],
        ],
    ];

    /** 5 real banner photos available. */
    private const BANNERS = [
        ['banner1.png', 'Free delivery on your first order'],
        ['banner2.png', 'Up to 20% off on Vitamins & Supplements'],
        ['banner3.png', 'Baby Care essentials, delivered fast'],
        ['banner4.png', 'Health devices for home monitoring'],
        ['banner5.png', 'Upload your prescription, we deliver'],
    ];

    protected $signature = 'pharmacy:seed-catalog
                            {--email=demo-pharmacy@example.com : Demo store owner email}
                            {--count=5 : Number of demo pharmacy stores to create}
                            {--lat= : Base latitude for the demo store cluster}
                            {--lng= : Base longitude for the demo store cluster}
                            {--city= : City name for demo stores}
                            {--address= : Address prefix for demo stores}
                            {--radius= : Delivery radius in km for demo stores (default: 15)}
                            {--fresh : Delete previously seeded PDEMO-* stores before seeding}';

    protected $description = 'Seed a cluster of demo approved pharmacy stores with categories, products, and images';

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
                'name' => 'Demo Pharmacy Owner',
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

        PharmacyStoreOwner::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['company_name' => 'Demo Pharmacy Co', 'approve' => true, 'active' => true, 'status' => 'approved']
        );

        $stores = [];
        for ($index = 0; $index < $count; $index++) {
            $stores[] = $this->seedStore($user->id, $index, $base);
        }

        $bannerCount = $this->seedBanners();

        $this->info("Seeded {$count} demo pharmacy store(s) near {$base['city']} ({$base['latitude']}, {$base['longitude']}).");
        $this->line('Stores: '.collect($stores)->pluck('name')->implode(', '));
        $this->line("Banners seeded: {$bannerCount}");
        $this->line("Owner login: {$email} / password");

        $demoOrder = $this->seedDemoRxOrder($stores[0]);
        if ($demoOrder) {
            $this->line("Demo Rx order seeded: {$demoOrder->order_no} (awaiting_rx_verification) — review it at /pharmacy-delivery/admin/prescriptions");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{latitude: float, longitude: float, city: string, address_prefix: string, delivery_radius_km: float}  $base
     */
    private function seedStore(int $userId, int $index, array $base): PharmacyStore
    {
        $branchCode = self::DEMO_BRANCH_PREFIX.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
        $name = self::STORE_NAMES[$index % count(self::STORE_NAMES)];
        if ($index >= count(self::STORE_NAMES)) {
            $name .= ' #'.(intdiv($index, count(self::STORE_NAMES)) + 1);
        }

        $storeImageFile = self::STORE_IMAGES[$index % count(self::STORE_IMAGES)];
        $logo = $this->ensureAsset("pharmacy-store/{$storeImageFile}", 'stores', $storeImageFile);

        $coordinates = $this->coordinatesForIndex($index, $base);
        $existing = PharmacyStore::withTrashed()->where('branch_code', $branchCode)->first();

        $store = PharmacyStore::query()->updateOrCreate(
            ['branch_code' => $branchCode],
            [
                'user_id' => $userId,
                'name' => $name,
                'slug' => $existing?->slug ?? PharmacyStore::uniqueSlug($name),
                'description' => 'Medicines and healthcare essentials, delivered fast.',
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

        foreach (PharmacyStoreTiming::demoWeek() as $day) {
            PharmacyStoreTiming::query()->updateOrCreate(
                ['pharmacy_store_id' => $store->id, 'day_of_week' => $day['day_of_week']],
                $day
            );
        }

        $this->seedCatalog($store);

        return $store;
    }

    private function seedCatalog(PharmacyStore $store): void
    {
        $sort = 0;
        foreach (self::CATEGORIES as $categoryName => $definition) {
            $categoryImage = $this->ensureAsset("category/{$definition['image']}", 'categories', $definition['image']);

            $category = PharmacyCategory::query()->updateOrCreate(
                ['pharmacy_store_id' => $store->id, 'name' => $categoryName],
                ['image' => $categoryImage, 'sort_order' => $sort++, 'active' => true]
            );

            $productSort = 0;
            foreach ($definition['items'] as [$file, $name, $price, $unitOfMeasure, $unitValue, $packSize]) {
                $productImage = $this->ensureAsset("items/{$definition['folder']}/{$file}", 'products', $file);

                PharmacyProduct::query()->updateOrCreate(
                    ['pharmacy_store_id' => $store->id, 'sku' => Str::slug($categoryName.'-'.$name)],
                    [
                        'pharmacy_category_id' => $category->id,
                        'name' => $name,
                        'image' => $productImage,
                        'unit_of_measure' => $unitOfMeasure,
                        'unit_value' => $unitValue,
                        'pack_size' => $packSize,
                        'price' => $price,
                        'stock_qty' => 100,
                        'requires_prescription' => false,
                        'is_available' => true,
                        'active' => true,
                        'sort_order' => $productSort++,
                    ]
                );
            }
        }

        // No real product photos were supplied for prescription-only medicines (unlike the
        // photographable OTC categories above), so this category is kept image-less on
        // purpose — it exists solely to give the admin Prescriptions/Rx-hold workflow real
        // requires_prescription items to exercise (see seedDemoRxOrder()).
        $rxCategory = PharmacyCategory::query()->updateOrCreate(
            ['pharmacy_store_id' => $store->id, 'name' => 'Prescription Medicines'],
            ['sort_order' => $sort++, 'active' => true]
        );

        $rxItems = [
            ['name' => 'Amoxicillin 500mg', 'generic_name' => 'Amoxicillin', 'manufacturer' => 'MediCore', 'strength' => '500mg', 'dosage_form' => 'Capsule', 'pack_size' => '10 capsules', 'price' => 95],
            ['name' => 'Metformin 500mg', 'generic_name' => 'Metformin', 'manufacturer' => 'MediCore', 'strength' => '500mg', 'dosage_form' => 'Tablet', 'pack_size' => '15 tablets', 'price' => 60],
        ];

        $rxSort = 0;
        foreach ($rxItems as $item) {
            PharmacyProduct::query()->updateOrCreate(
                ['pharmacy_store_id' => $store->id, 'sku' => Str::slug('rx-'.$item['name'])],
                [
                    'pharmacy_category_id' => $rxCategory->id,
                    'name' => $item['name'],
                    'generic_name' => $item['generic_name'],
                    'manufacturer' => $item['manufacturer'],
                    'strength' => $item['strength'],
                    'dosage_form' => $item['dosage_form'],
                    'pack_size' => $item['pack_size'],
                    'unit_of_measure' => 'pack',
                    'unit_value' => 1,
                    'price' => $item['price'],
                    'stock_qty' => 60,
                    'requires_prescription' => true,
                    'is_available' => true,
                    'active' => true,
                    'sort_order' => $rxSort++,
                ]
            );
        }
    }

    /** Seed the (platform-wide, not per-store) home-screen banners. Returns the count seeded. */
    private function seedBanners(): int
    {
        $sort = 0;
        foreach (self::BANNERS as [$file, $title]) {
            $image = $this->ensureAsset("banners/{$file}", 'banners', $file);

            PharmacyBanner::query()->updateOrCreate(
                ['title' => $title],
                ['image' => $image, 'link_type' => 'none', 'sort_order' => $sort++, 'active' => true]
            );
        }

        return count(self::BANNERS);
    }

    /**
     * Copy a supplied seed asset into the public disk if it isn't already there.
     * Returns the stored filename (usable directly in a model's `image`/`logo` column),
     * or null if the source file is missing (e.g. a partial `data/pharmacy` checkout).
     */
    private function ensureAsset(string $relativeSourcePath, string $targetSubdir, string $filename): ?string
    {
        $source = self::ASSET_BASE.'/'.$relativeSourcePath;

        if (! is_file($source)) {
            $this->warn("Seed asset missing, skipping image: {$relativeSourcePath}");

            return null;
        }

        $disk = Storage::disk('local');
        $targetPath = "uploads/pharmacy/{$targetSubdir}/{$filename}";

        if (! $disk->exists($targetPath)) {
            $disk->put($targetPath, file_get_contents($source));
        }

        return $filename;
    }

    /**
     * Create one demo order sitting in AwaitingRxVerification, with a real attached
     * prescription, so the admin Prescriptions page and the Rx-aware Orders page have
     * something to exercise end to end. Built directly via Eloquent (not the checkout
     * API, which doesn't exist in this admin-panel-first phase) but exercises the same
     * PharmacyOrderStatus/PharmacyPrescription shapes a real checkout would produce.
     */
    private function seedDemoRxOrder(PharmacyStore $store): ?PharmacyOrder
    {
        $rxProduct = PharmacyProduct::query()
            ->where('pharmacy_store_id', $store->id)
            ->where('requires_prescription', true)
            ->first();

        $otcProduct = PharmacyProduct::query()
            ->where('pharmacy_store_id', $store->id)
            ->where('requires_prescription', false)
            ->first();

        if (! $rxProduct || ! $otcProduct) {
            return null;
        }

        $customer = User::query()->where('email', 'demo-pharmacy-customer@example.com')->first();
        if (! $customer) {
            $customer = User::create([
                'name' => 'Demo Pharmacy Customer',
                'email' => 'demo-pharmacy-customer@example.com',
                'mobile' => '9999900001',
                'password' => bcrypt('password'),
                'active' => true,
            ]);
        }

        $rxLineTotal = (float) $rxProduct->effective_price;
        $otcLineTotal = (float) $otcProduct->effective_price;
        $subtotal = $rxLineTotal + $otcLineTotal;
        $deliveryFee = 20.0;

        $order = PharmacyOrder::create([
            'user_id' => $customer->id,
            'pharmacy_store_id' => $store->id,
            'order_no' => PharmacyOrderService::generateOrderNo(),
            'status' => PharmacyOrderStatus::AwaitingRxVerification,
            'channel' => 'online',
            'type' => 'delivery',
            'delivery_lat' => $store->latitude,
            'delivery_lng' => $store->longitude,
            'delivery_address' => $store->address,
            'base_price' => $subtotal,
            'total_price' => $subtotal + $deliveryFee,
            'delivery_fee' => $deliveryFee,
            'store_price' => $subtotal,
            'payment_method' => 'cash',
            'is_paid' => false,
            'otp' => (string) random_int(1000, 9999),
            'notes' => 'Demo order seeded by pharmacy:seed-catalog for Rx-review testing.',
        ]);

        PharmacyOrderItem::create([
            'pharmacy_order_id' => $order->id,
            'pharmacy_product_id' => $rxProduct->id,
            'quantity' => 1,
            'base_price' => $rxLineTotal,
            'price' => $rxLineTotal,
            'status' => PharmacyOrderItem::STATUS_ACTIVE,
        ]);

        PharmacyOrderItem::create([
            'pharmacy_order_id' => $order->id,
            'pharmacy_product_id' => $otcProduct->id,
            'quantity' => 1,
            'base_price' => $otcLineTotal,
            'price' => $otcLineTotal,
            'status' => PharmacyOrderItem::STATUS_ACTIVE,
        ]);

        $filePath = 'uploads/pharmacy/prescriptions/demo-prescription.png';
        if (! Storage::disk('local')->exists($filePath)) {
            // 1x1 transparent PNG placeholder — good enough to exercise the "view uploaded file" link.
            $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
            Storage::disk('local')->put($filePath, $pixel);
        }

        $prescription = PharmacyPrescription::create([
            'user_id' => $customer->id,
            'pharmacy_order_id' => $order->id,
            'file_path' => $filePath,
            'status' => PharmacyPrescription::STATUS_PENDING,
        ]);

        PharmacyPrescriptionItem::create([
            'pharmacy_prescription_id' => $prescription->id,
            'pharmacy_product_id' => $rxProduct->id,
            'quantity_requested' => 1,
        ]);

        return $order;
    }

    /**
     * @return array{latitude: float, longitude: float, city: string, address_prefix: string, delivery_radius_km: float}
     */
    private function resolveBaseLocation(): array
    {
        $base = [
            'latitude' => (float) (config('pharmacy.demo_catalog.base_latitude') ?: 12.9716),
            'longitude' => (float) (config('pharmacy.demo_catalog.base_longitude') ?: 77.5946),
            'city' => config('pharmacy.demo_catalog.base_city') ?: 'Bengaluru',
            'address_prefix' => config('pharmacy.demo_catalog.base_address_prefix') ?: 'MG Road',
            'delivery_radius_km' => (float) (config('pharmacy.demo_catalog.delivery_radius_km') ?: 15),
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
        $storeIds = PharmacyStore::withTrashed()
            ->where('branch_code', 'like', self::DEMO_BRANCH_PREFIX.'%')
            ->pluck('id');

        if ($storeIds->isEmpty()) {
            return;
        }

        try {
            PharmacyStore::query()->whereIn('id', $storeIds)->forceDelete();
            $this->line("Purged {$storeIds->count()} previously seeded demo store(s).");
        } catch (\Illuminate\Database\QueryException $e) {
            // A demo store with real order history (products referenced by
            // pharmacy_order_items, ON DELETE RESTRICT) can't be force-deleted —
            // leave it in place rather than lose order data.
            $this->warn('Could not purge one or more previously seeded stores because they have order history; leaving them in place.');
        }
    }
}
