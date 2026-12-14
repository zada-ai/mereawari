<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_store_owner_needed_documents')) {
            Schema::create('food_store_owner_needed_documents', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('doc_type')->default('image');
                $table->string('image_type')->nullable();
                $table->string('document_name_front')->nullable();
                $table->string('document_name_back')->nullable();
                $table->boolean('has_identify_number')->default(false);
                $table->string('identify_number_locale_key')->nullable();
                $table->boolean('has_expiry_date')->default(false);
                $table->boolean('is_editable')->default(true);
                $table->boolean('is_required')->default(true);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('food_store_needed_documents')) {
            Schema::create('food_store_needed_documents', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('doc_type')->default('image');
                $table->string('image_type')->nullable();
                $table->string('document_name_front')->nullable();
                $table->string('document_name_back')->nullable();
                $table->boolean('has_identify_number')->default(false);
                $table->string('identify_number_locale_key')->nullable();
                $table->boolean('has_expiry_date')->default(false);
                $table->boolean('is_editable')->default(true);
                $table->boolean('is_required')->default(true);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_store_needed_documents');
        Schema::dropIfExists('food_store_owner_needed_documents');
    }
};
