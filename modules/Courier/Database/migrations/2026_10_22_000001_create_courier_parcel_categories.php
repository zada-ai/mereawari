<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "What are you sending?": Gifts, Documents, ... Admin-managed and translated; a flat surcharge
        // per parcel; `blocked` categories are shown as items we do not carry and cannot be ordered.
        Schema::create('courier_parcel_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('image')->nullable();
            $table->decimal('surcharge', 12, 2)->default(0);
            $table->boolean('default_fragile')->default(false);
            $table->boolean('blocked')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('courier_parcel_category_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('locale', 20);
            $table->string('name', 80);
            $table->string('description', 255)->nullable();

            $table->foreign('category_id', 'courier_cat_trans_fk')->references('id')->on('courier_parcel_categories')->cascadeOnDelete();
            $table->unique(['category_id', 'locale'], 'courier_cat_trans_unique');
        });

        // The surcharge is folded into size_fare (a per-parcel add-on) so refunds and totals keep working;
        // category_fare is the snapshot that lets the breakdown show it on its own.
        Schema::table('courier_parcels', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable()->after('size_tier_id');
            $table->decimal('category_fare', 12, 2)->default(0)->after('size_fare');
            $table->foreign('category_id', 'courier_parcels_category_fk')->references('id')->on('courier_parcel_categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // sqlite cannot drop a foreign key or the column it sits on; there the whole parcels table goes with the module anyway.
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('courier_parcels', function (Blueprint $table) {
                $table->dropForeign('courier_parcels_category_fk');
                $table->dropColumn(['category_id', 'category_fare']);
            });
        }
        Schema::dropIfExists('courier_parcel_category_translations');
        Schema::dropIfExists('courier_parcel_categories');
    }
};
