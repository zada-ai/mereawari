<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_store_staff', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->index();
            $table->unsignedBigInteger('pharmacy_store_owner_id')->index();
            $table->string('role');
            $table->string('display_name')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('invited_by_user_id')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->foreign('pharmacy_store_owner_id')->references('id')->on('pharmacy_store_owners')->cascadeOnDelete();
        });

        Schema::create('pharmacy_store_staff_branches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_store_staff_id');
            $table->unsignedBigInteger('pharmacy_store_id');
            $table->timestamps();

            $table->foreign('pharmacy_store_staff_id', 'pssb_staff_fk')->references('id')->on('pharmacy_store_staff')->cascadeOnDelete();
            $table->foreign('pharmacy_store_id', 'pssb_store_fk')->references('id')->on('pharmacy_stores')->cascadeOnDelete();
            $table->unique(['pharmacy_store_staff_id', 'pharmacy_store_id'], 'pssb_staff_store_unique');
        });

        Schema::create('pharmacy_store_timings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_store_id')->index();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->timestamps();

            $table->foreign('pharmacy_store_id')->references('id')->on('pharmacy_stores')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_store_timings');
        Schema::dropIfExists('pharmacy_store_staff_branches');
        Schema::dropIfExists('pharmacy_store_staff');
    }
};
