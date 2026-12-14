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
        Schema::table('driver_needed_documents', function (Blueprint $table) {
            $table->uuid('service_location_id')->nullable();

            $table->foreign('service_location_id')
                ->references('id')
                ->on('service_locations')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('driver_needed_documents', function (Blueprint $table) {
            $table->dropForeign(['service_location_id']);
            $table->dropColumn('service_location_id');
        });
    }
};
