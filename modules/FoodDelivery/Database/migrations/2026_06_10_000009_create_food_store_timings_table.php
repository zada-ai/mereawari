<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_store_timings')) {
            Schema::create('food_store_timings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('food_store_id');
                $table->unsignedTinyInteger('day_of_week');
                $table->time('open_time')->nullable();
                $table->time('close_time')->nullable();
                $table->boolean('is_closed')->default(false);
                $table->timestamps();

                $table->foreign('food_store_id', 'food_store_timings_store_fk')
                    ->references('id')->on('food_stores')->cascadeOnDelete();
                $table->unique(['food_store_id', 'day_of_week'], 'food_store_timings_day_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_store_timings');
    }
};
