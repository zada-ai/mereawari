<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_store_tags')) {
            Schema::create('ecommerce_store_tags', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('image')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ecommerce_store_tag_pivot')) {
            Schema::create('ecommerce_store_tag_pivot', function (Blueprint $table) {
                $table->foreignId('ecommerce_store_id')->constrained('ecommerce_stores')->cascadeOnDelete();
                $table->foreignId('ecommerce_store_tag_id')->constrained('ecommerce_store_tags')->cascadeOnDelete();
                $table->primary(['ecommerce_store_id', 'ecommerce_store_tag_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_store_tag_pivot');
        Schema::dropIfExists('ecommerce_store_tags');
    }
};
