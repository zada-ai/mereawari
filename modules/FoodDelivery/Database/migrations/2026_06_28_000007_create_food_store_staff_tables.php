<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_store_staff')) {
            Schema::create('food_store_staff', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreignId('food_store_owner_id')->constrained('food_store_owners')->cascadeOnDelete();
                $table->string('role');
                $table->string('display_name')->nullable();
                $table->string('phone')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('invited_by_user_id')->nullable();
                $table->timestamp('last_login_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unique(['food_store_owner_id', 'user_id'], 'food_store_staff_owner_user_unique');
            });
        }

        if (! Schema::hasTable('food_store_staff_branches')) {
            Schema::create('food_store_staff_branches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_store_staff_id')->constrained('food_store_staff')->cascadeOnDelete();
                $table->foreignId('food_store_id')->constrained('food_stores')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['food_store_staff_id', 'food_store_id'], 'food_store_staff_branch_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_store_staff_branches');
        Schema::dropIfExists('food_store_staff');
    }
};
