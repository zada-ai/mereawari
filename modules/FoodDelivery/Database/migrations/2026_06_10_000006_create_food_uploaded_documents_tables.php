<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_store_owner_documents')) {
            Schema::create('food_store_owner_documents', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreignId('document_id')->constrained('food_store_owner_needed_documents')->cascadeOnDelete();
                $table->string('image');
                $table->string('back_image')->nullable();
                $table->string('identify_number')->nullable();
                $table->timestamp('expiry_date')->nullable();
                $table->text('comment')->nullable();
                $table->unsignedTinyInteger('document_status')->default(3);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unique(['user_id', 'document_id']);
            });
        }

        if (! Schema::hasTable('food_store_documents')) {
            Schema::create('food_store_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_store_id')->constrained('food_stores')->cascadeOnDelete();
                $table->foreignId('document_id')->constrained('food_store_needed_documents')->cascadeOnDelete();
                $table->string('image');
                $table->string('back_image')->nullable();
                $table->string('identify_number')->nullable();
                $table->timestamp('expiry_date')->nullable();
                $table->text('comment')->nullable();
                $table->unsignedTinyInteger('document_status')->default(3);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['food_store_id', 'document_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_store_documents');
        Schema::dropIfExists('food_store_owner_documents');
    }
};
