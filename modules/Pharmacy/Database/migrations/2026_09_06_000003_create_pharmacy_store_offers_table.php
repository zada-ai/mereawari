<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pharmacy_store_offers')) {
            Schema::create('pharmacy_store_offers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pharmacy_store_id')->constrained('pharmacy_stores')->cascadeOnDelete();
                $table->foreignId('pharmacy_promo_code_id')->nullable()->constrained('pharmacy_promo_codes')->nullOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('discount_type')->default('percentage');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->decimal('min_order_value', 10, 2)->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_store_offers');
    }
};
