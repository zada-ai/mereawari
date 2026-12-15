<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pharmacy_store_tags')) {
            Schema::create('pharmacy_store_tags', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('image')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pharmacy_store_tag_pivot')) {
            Schema::create('pharmacy_store_tag_pivot', function (Blueprint $table) {
                $table->foreignId('pharmacy_store_id')->constrained('pharmacy_stores')->cascadeOnDelete();
                $table->foreignId('pharmacy_store_tag_id')->constrained('pharmacy_store_tags')->cascadeOnDelete();
                $table->primary(['pharmacy_store_id', 'pharmacy_store_tag_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_store_tag_pivot');
        Schema::dropIfExists('pharmacy_store_tags');
    }
};
