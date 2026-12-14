<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grocery_store_tags')) {
            Schema::create('grocery_store_tags', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('image')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('grocery_store_tag_pivot')) {
            Schema::create('grocery_store_tag_pivot', function (Blueprint $table) {
                $table->foreignId('grocery_store_id')->constrained('grocery_stores')->cascadeOnDelete();
                $table->foreignId('grocery_store_tag_id')->constrained('grocery_store_tags')->cascadeOnDelete();
                $table->primary(['grocery_store_id', 'grocery_store_tag_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_store_tag_pivot');
        Schema::dropIfExists('grocery_store_tags');
    }
};
