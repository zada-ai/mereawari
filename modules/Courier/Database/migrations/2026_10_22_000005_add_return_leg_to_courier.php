<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A return job brings parcels that could not be delivered back to the sender. It is its own job,
        // linked to the one it came from. (`leg` is not used: marketplace jobs already use it.)
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->uuid('return_of_order_id')->nullable()->after('order_no')->index();
            // cash | paid | unpaid | waived. `unpaid` = the sender's wallet could not cover it when the
            // return was created; the platform paid the driver and the fee is owed (return_fee_due).
            $table->string('return_fee_status', 12)->nullable()->after('tip_paid_at');
            $table->decimal('return_fee_due', 12, 2)->default(0)->after('return_fee_status');
        });

        Schema::table('courier_parcels', function (Blueprint $table) {
            // The parcel on the original job that this return-job parcel is carrying back.
            $table->unsignedBigInteger('return_of_parcel_id')->nullable()->after('category_fare')->index();
        });
    }

    public function down(): void
    {
        Schema::table('courier_parcels', function (Blueprint $table) {
            $table->dropIndex(['return_of_parcel_id']); // some databases will not drop an indexed column
            $table->dropColumn('return_of_parcel_id');
        });
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->dropIndex(['return_of_order_id']);
            $table->dropColumn(['return_of_order_id', 'return_fee_status', 'return_fee_due']);
        });
    }
};
