<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_cuisines')) {
            Schema::create('food_cuisines', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('image')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->text('translation_dataset')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('food_cuisine_translations')) {
            Schema::create('food_cuisine_translations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_cuisine_id')->constrained('food_cuisines')->cascadeOnDelete();
                $table->string('name');
                $table->string('locale', 10);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_cuisine_translations');
        Schema::dropIfExists('food_cuisines');
    }
};
