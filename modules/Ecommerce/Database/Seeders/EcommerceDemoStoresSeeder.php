<?php

namespace Modules\Ecommerce\Database\Seeders;

use App\Base\Constants\Auth\Role;
use App\Models\Admin\ServiceLocation;
use App\Models\Admin\Zone;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceStoreTag;
use Modules\Ecommerce\Models\EcommerceStoreTiming;

/**
 * Demo marketplace sellers (default 60), each with its own owner user, approved + open,
 * 24x7 timings and a couple of browse tags. Idempotent: keyed on branch_code DEMO-ECOM-###.
 *
 *   php artisan db:seed --class="Modules\Ecommerce\Database\Seeders\EcommerceDemoStoresSeeder"
 *   ECOM_DEMO_STORES=100 php artisan db:seed --class="Modules\Ecommerce\Database\Seeders\EcommerceDemoStoresSeeder"
 *
 * Demo owners log in with mobile 9000000001.. and password "password".
 */
class EcommerceDemoStoresSeeder extends Seeder
{
    private const NAMES = [
        'Urban Threads', 'Gadget Galaxy', 'Home Nest', 'Book Barn', 'Sole Mate Footwear', 'Glow Beauty Hub',
        'Tech Bazaar', 'Kids Kingdom', 'Fit Gear Pro', 'Cozy Corner Decor', 'Pixel Mobiles', 'Trendy Ethnics',
        'Kitchen Kraft', 'Gift Garden', 'Sports Arena', 'Pet Pals', 'Stationery Studio', 'Watch World',
        'Jewel Junction', 'Bag Bazaar',
    ];

    private const CITIES = ['Chennai', 'Coimbatore', 'Madurai', 'Bengaluru', 'Hyderabad', 'Mumbai', 'Pune', 'Delhi'];

    private const STREETS = ['Anna Salai', 'Gandhi', 'Nehru', 'Market', 'Temple', 'Lake View', 'Station', 'Mill', 'Park', 'Church'];

    private const TAGS = ['Fashion', 'Electronics', 'Home & Living', 'Beauty', 'Books', 'Sports', 'Toys & Kids', 'Gifts'];

    public function run(): void
    {
        $count = (int) env('ECOM_DEMO_STORES', 60);

        $zone = Zone::query()->first();
        $location = ServiceLocation::query()->first();
        // Center point: ECOM_DEMO_LAT / ECOM_DEMO_LNG override the zone's center; stores
        // are scattered within ECOM_DEMO_RADIUS_KM (default 5) of it.
        $baseLat = (float) (env('ECOM_DEMO_LAT') ?? $zone->lat ?? $zone->latitude ?? 13.0827);
        $baseLng = (float) (env('ECOM_DEMO_LNG') ?? $zone->lng ?? $zone->longitude ?? 80.2707);
        $radiusKm = (float) env('ECOM_DEMO_RADIUS_KM', 5);
        $latSpread = $radiusKm / 111;
        $lngSpread = $radiusKm / (111 * max(cos(deg2rad($baseLat)), 0.01));

        $tagIds = collect(self::TAGS)->map(fn ($name, $i) => EcommerceStoreTag::firstOrCreate(
            ['name' => $name],
            ['active' => true, 'sort_order' => $i]
        )->id)->all();

        $created = 0;

        for ($i = 1; $i <= $count; $i++) {
            $code = sprintf('DEMO-ECOM-%03d', $i);

            if (EcommerceStore::withTrashed()->where('branch_code', $code)->exists()) {
                continue;
            }

            $name = self::NAMES[($i - 1) % count(self::NAMES)].' '.(intdiv($i - 1, count(self::NAMES)) + 1);
            $city = self::CITIES[$i % count(self::CITIES)];
            $mobile = (string) (9000000000 + $i);

            DB::transaction(function () use ($i, $code, $name, $city, $mobile, $zone, $location, $baseLat, $baseLng, $latSpread, $lngSpread, $tagIds) {
                $user = User::firstOrCreate(
                    ['mobile' => $mobile],
                    [
                        'name' => $name.' Owner',
                        'email' => "ecom.seller{$i}@demo.test",
                        'password' => bcrypt('password'),
                        'active' => true,
                    ]
                );
                if (! $user->hasRole(Role::STORE_OWNER)) {
                    $user->attachRole(Role::STORE_OWNER);
                }

                EcommerceStoreOwner::firstOrCreate(
                    ['user_id' => $user->id],
                    ['company_name' => $name.' Pvt Ltd', 'approve' => true, 'active' => true, 'status' => 'approved']
                );

                $store = EcommerceStore::create([
                    'user_id' => $user->id,
                    'name' => $name,
                    'branch_code' => $code,
                    'description' => "Demo marketplace seller #{$i} — quality products, fast dispatch.",
                    'service_location_id' => $location?->id,
                    'zone_id' => $zone?->id,
                    'latitude' => round($baseLat + (mt_rand(-1000, 1000) / 1000) * $latSpread, 7),
                    'longitude' => round($baseLng + (mt_rand(-1000, 1000) / 1000) * $lngSpread, 7),
                    'address' => mt_rand(1, 250).', '.self::STREETS[array_rand(self::STREETS)].' Road',
                    'city' => $city,
                    'postal_code' => (string) mt_rand(600001, 600120),
                    'handling_fee' => [0, 10, 20][$i % 3],
                    'free_shipping_threshold' => $i % 2 ? 999 : null,
                    'preparation_time_mins' => [60, 120, 240][$i % 3],
                    'auto_accept_orders' => $i % 4 === 0,
                    'approve' => true,
                    'active' => true,
                    'is_open' => true,
                    'status' => 'approved',
                    'rating' => round(mt_rand(30, 50) / 10, 2),
                    'rating_count' => mt_rand(5, 400),
                ]);

                foreach (EcommerceStoreTiming::demoWeek() as $day) {
                    $store->timings()->create($day);
                }

                $store->tags()->sync(collect($tagIds)->shuffle()->take(2)->all());
            });

            $created++;
        }

        $this->command?->info("Ecommerce demo stores: {$created} created, ".($count - $created).' already existed.');
    }
}
