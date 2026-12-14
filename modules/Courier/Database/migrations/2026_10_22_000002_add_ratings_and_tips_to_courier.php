<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One rating per order, from the customer, for the driver who delivered it. A skipped row has
        // no stars: it only records that the customer was asked, so the app stops asking.
        Schema::create('courier_order_ratings', function (Blueprint $table) {
            $table->id();
            $table->uuid('courier_order_id')->unique();
            $table->unsignedInteger('user_id')->nullable();
            $table->unsignedInteger('driver_id')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('comment', 500)->nullable();
            $table->json('tags')->nullable();
            $table->boolean('skipped')->default(false);
            $table->timestamps();

            $table->foreign('courier_order_id', 'courier_ratings_order_fk')->references('id')->on('courier_orders')->cascadeOnDelete();
            $table->index(['driver_id', 'rating'], 'courier_ratings_driver_idx');
        });

        // Tip: 100% the driver's. `held` = prepaid with the order and waiting for delivery (refunded
        // if the job fails or is cancelled); `paid` = in the driver's wallet; `refunded` = given back.
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->decimal('tip_amount', 12, 2)->default(0)->after('cod_fee');
            $table->string('tip_status', 12)->nullable()->after('tip_amount');
            $table->timestamp('tip_paid_at')->nullable()->after('tip_status');
        });
    }

    public function down(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->dropColumn(['tip_amount', 'tip_status', 'tip_paid_at']);
        });
        Schema::dropIfExists('courier_order_ratings');
    }
};
