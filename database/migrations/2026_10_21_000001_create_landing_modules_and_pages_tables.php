<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_modules', function (Blueprint $table) {
            $table->id();
            // Matches a key in config/admin_modules.php (taxi, food, grocery, ...).
            $table->string('key')->unique();
            $table->string('icon')->nullable();
            $table->string('image')->nullable();
            // Null = use the module's storefront_route from config/admin_modules.php.
            $table->string('cta_url')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('landing_module_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('landing_module_id');
            $table->string('locale', 20);
            $table->string('name');
            $table->string('tagline')->nullable();
            // List of {title, text} steps.
            $table->json('steps')->nullable();
            $table->string('cta_label')->nullable();
            $table->timestamps();

            $table->unique(['landing_module_id', 'locale']);
            $table->foreign('landing_module_id')->references('id')->on('landing_modules')->cascadeOnDelete();
        });

        Schema::create('landing_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('landing_page_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('landing_page_id');
            $table->string('locale', 20);
            $table->string('title');
            $table->longText('body')->nullable();
            $table->timestamps();

            $table->unique(['landing_page_id', 'locale']);
            $table->foreign('landing_page_id')->references('id')->on('landing_pages')->cascadeOnDelete();
        });

        $this->seedModules();
        $this->seedLegalPages();
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_page_translations');
        Schema::dropIfExists('landing_pages');
        Schema::dropIfExists('landing_module_translations');
        Schema::dropIfExists('landing_modules');
    }

    private function seedModules(): void
    {
        $now = now();
        $order = 0;

        foreach ($this->defaultModules() as $key => $content) {
            $id = DB::table('landing_modules')->insertGetId([
                'key' => $key,
                'icon' => config("admin_modules.$key.icon"),
                'sort_order' => $order++,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('landing_module_translations')->insert([
                'landing_module_id' => $id,
                'locale' => 'en',
                'name' => $content['name'],
                'tagline' => $content['tagline'],
                'steps' => json_encode($content['steps']),
                'cta_label' => $content['cta_label'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Copy the legal text from the old multi-page landing site (landing_quicklinks, one row per
     * locale) so existing content is not lost. The old table is left untouched.
     */
    private function seedLegalPages(): void
    {
        $now = now();
        $pages = ['privacy' => 'Privacy Policy', 'terms' => 'Terms & Conditions', 'compliance' => 'Compliance'];
        $quickLinks = Schema::hasTable('landing_quicklinks') ? DB::table('landing_quicklinks')->get() : collect();

        foreach ($pages as $slug => $defaultTitle) {
            $pageId = DB::table('landing_pages')->insertGetId([
                'slug' => $slug,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $seen = [];

            foreach ($quickLinks as $row) {
                $locale = strtolower((string) $row->locale);
                $body = $row->{$slug} ?? null;

                if ($locale === '' || isset($seen[$locale]) || $body === null || trim(strip_tags($body)) === '') {
                    continue;
                }

                $seen[$locale] = true;

                DB::table('landing_page_translations')->insert([
                    'landing_page_id' => $pageId,
                    'locale' => $locale,
                    'title' => trim((string) ($row->{$slug . '_title'} ?? '')) ?: $defaultTitle,
                    'body' => $body,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! isset($seen['en'])) {
                DB::table('landing_page_translations')->insert([
                    'landing_page_id' => $pageId,
                    'locale' => 'en',
                    'title' => $defaultTitle,
                    'body' => '',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function defaultModules(): array
    {
        return [
            'taxi' => [
                'name' => 'Taxi & Delivery',
                'tagline' => 'Book a ride or send a parcel in minutes.',
                'cta_label' => 'Book a ride',
                'steps' => [
                    ['title' => 'Set your trip', 'text' => 'Enter your pickup and drop-off locations and choose a vehicle.'],
                    ['title' => 'Confirm the fare', 'text' => 'See the estimated fare up front and pick how you want to pay.'],
                    ['title' => 'Meet your driver', 'text' => 'A nearby driver accepts and you can follow them live on the map.'],
                    ['title' => 'Arrive and rate', 'text' => 'Pay at the end of the trip and rate your driver.'],
                ],
            ],
            'food' => [
                'name' => 'Food Delivery',
                'tagline' => 'Your favourite restaurants, delivered to your door.',
                'cta_label' => 'Order food',
                'steps' => [
                    ['title' => 'Choose a restaurant', 'text' => 'Browse restaurants near you and filter by cuisine or rating.'],
                    ['title' => 'Build your order', 'text' => 'Add dishes to your cart and customise them.'],
                    ['title' => 'Checkout', 'text' => 'Confirm your address and pay online or on delivery.'],
                    ['title' => 'Track delivery', 'text' => 'Follow your order from the kitchen to your door.'],
                ],
            ],
            'grocery' => [
                'name' => 'Grocery Delivery',
                'tagline' => 'Fresh groceries and daily essentials from local stores.',
                'cta_label' => 'Shop groceries',
                'steps' => [
                    ['title' => 'Pick a store', 'text' => 'Find supermarkets and local shops that deliver to your address.'],
                    ['title' => 'Fill your basket', 'text' => 'Search or browse aisles and add what you need.'],
                    ['title' => 'Checkout', 'text' => 'Choose a delivery slot and pay securely.'],
                    ['title' => 'Receive your order', 'text' => 'A driver brings your groceries and you track them live.'],
                ],
            ],
            'pharmacy' => [
                'name' => 'Pharmacy Delivery',
                'tagline' => 'Medicines and health products delivered safely.',
                'cta_label' => 'Order medicines',
                'steps' => [
                    ['title' => 'Find a pharmacy', 'text' => 'Choose a licensed pharmacy near you.'],
                    ['title' => 'Add products', 'text' => 'Search for medicines and health products, or upload a prescription.'],
                    ['title' => 'Checkout', 'text' => 'Confirm your address and pay online.'],
                    ['title' => 'Get it delivered', 'text' => 'Your order arrives at your door and you can track it live.'],
                ],
            ],
            'ecommerce' => [
                'name' => 'Marketplace',
                'tagline' => 'Shop products from many sellers in one place.',
                'cta_label' => 'Start shopping',
                'steps' => [
                    ['title' => 'Browse products', 'text' => 'Search or explore categories and brands.'],
                    ['title' => 'Add to cart', 'text' => 'Pick your options and add items from one or more sellers.'],
                    ['title' => 'Checkout', 'text' => 'Enter your address and pay securely.'],
                    ['title' => 'Delivered to you', 'text' => 'Track your parcel and review what you bought.'],
                ],
            ],
            'courier' => [
                'name' => 'Courier',
                'tagline' => 'Send packages across town quickly.',
                'cta_label' => 'Send a package',
                'steps' => [
                    ['title' => 'Enter the details', 'text' => 'Add the pickup and drop-off addresses and describe the package.'],
                    ['title' => 'Get a quote', 'text' => 'See the price before you confirm.'],
                    ['title' => 'Courier picks up', 'text' => 'A nearby courier collects your package.'],
                    ['title' => 'Delivered', 'text' => 'Follow the delivery and get a confirmation on arrival.'],
                ],
            ],
        ];
    }
};
