<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_delivery_ratings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_sub_order_id');
            $table->foreign('ecommerce_sub_order_id', 'ecdr_sub_order_fk')->references('id')->on('ecommerce_sub_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            // The courier who delivered it, kept even if the job record is pruned; null when it is not known.
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 500)->nullable();
            $table->json('tags')->nullable();
            $table->timestamps();

            $table->unique('ecommerce_sub_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_delivery_ratings');
    }
};
