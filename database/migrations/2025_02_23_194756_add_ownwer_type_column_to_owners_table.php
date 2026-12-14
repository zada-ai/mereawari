<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            $table->string('owner_type')->nullable();
            $table->string('tax_identification')->nullable();
            $table->string('no_of_vehicle')->nullable();
            $table->string('referal_code')->nullable();
            $table->string('share')->nullable();
            $table->decimal('total_withdraw_amount', 15, 2)->default(0);
            $table->decimal('owner_wallet', 15, 2)->default(0);
            $table->string('package')->nullable();
            $table->boolean('can_edit_approve')->default(0);




        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            //
        });
    }
};
