<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_sections', function (Blueprint $table) {
            $table->id();
            // A key of config/landing_sections.php.
            $table->string('key')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('landing_section_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('landing_section_id');
            $table->string('locale', 20);
            $table->string('title')->nullable();
            $table->text('subtitle')->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();

            $table->unique(['landing_section_id', 'locale']);
            $table->foreign('landing_section_id')->references('id')->on('landing_sections')->cascadeOnDelete();
        });

        Schema::create('landing_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('landing_section_id');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('icon')->nullable();
            $table->string('image')->nullable();
            $table->string('link')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();

            $table->index(['landing_section_id', 'sort_order']);
            $table->foreign('landing_section_id')->references('id')->on('landing_sections')->cascadeOnDelete();
        });

        Schema::create('landing_item_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('landing_item_id');
            $table->string('locale', 20);
            $table->string('title')->nullable();
            $table->text('text')->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();

            $table->unique(['landing_item_id', 'locale']);
            $table->foreign('landing_item_id')->references('id')->on('landing_items')->cascadeOnDelete();
        });

        $this->seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_item_translations');
        Schema::dropIfExists('landing_items');
        Schema::dropIfExists('landing_section_translations');
        Schema::dropIfExists('landing_sections');
    }

    /** One row per section of config/landing_sections.php, in page order, plus demo stats. */
    private function seed(): void
    {
        $now = now();
        $ids = [];

        foreach (array_keys(config('landing_sections', [])) as $order => $key) {
            $ids[$key] = DB::table('landing_sections')->insertGetId([
                'key' => $key,
                'is_active' => true,
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! isset($ids['stats'])) {
            return;
        }

        DB::table('landing_section_translations')->insert([
            'landing_section_id' => $ids['stats'],
            'locale' => 'en',
            'title' => 'Trusted by people across the city',
            'subtitle' => 'Join the growing community of customers, stores and delivery partners.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $demo = [
            ['ri-user-smile-line', '50,000+', 'Happy customers'],
            ['ri-store-2-line', '1,200+', 'Partner stores'],
            ['ri-e-bike-2-line', '3,500+', 'Delivery partners'],
            ['ri-shopping-bag-3-line', '250,000+', 'Orders delivered'],
        ];

        foreach ($demo as $position => [$icon, $value, $label]) {
            $itemId = DB::table('landing_items')->insertGetId([
                'landing_section_id' => $ids['stats'],
                'sort_order' => $position,
                'is_active' => true,
                'icon' => $icon,
                'value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('landing_item_translations')->insert([
                'landing_item_id' => $itemId,
                'locale' => 'en',
                'title' => $label,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
