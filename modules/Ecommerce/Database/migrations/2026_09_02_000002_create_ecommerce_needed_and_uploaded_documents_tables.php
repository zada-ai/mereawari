<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_store_owner_needed_documents', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('doc_type')->nullable();
            $table->string('document_name_front')->nullable();
            $table->string('document_name_back')->nullable();
            $table->boolean('has_identify_number')->default(false);
            $table->boolean('has_expiry_date')->default(false);
            $table->boolean('is_editable')->default(true);
            $table->boolean('is_required')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('ecommerce_store_needed_documents', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('doc_type')->nullable();
            $table->string('document_name_front')->nullable();
            $table->string('document_name_back')->nullable();
            $table->boolean('has_identify_number')->default(false);
            $table->boolean('has_expiry_date')->default(false);
            $table->boolean('is_editable')->default(true);
            $table->boolean('is_required')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('ecommerce_store_owner_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id')->index();
            $table->unsignedBigInteger('document_id');
            $table->string('image')->nullable();
            $table->string('back_image')->nullable();
            $table->string('identify_number')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('comment')->nullable();
            $table->unsignedTinyInteger('document_status')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('owner_id')->references('id')->on('ecommerce_store_owners')->cascadeOnDelete();
            $table->foreign('document_id')->references('id')->on('ecommerce_store_owner_needed_documents')->cascadeOnDelete();
        });

        Schema::create('ecommerce_store_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->index();
            $table->unsignedBigInteger('document_id');
            $table->string('image')->nullable();
            $table->string('back_image')->nullable();
            $table->string('identify_number')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('comment')->nullable();
            $table->unsignedTinyInteger('document_status')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('store_id')->references('id')->on('ecommerce_stores')->cascadeOnDelete();
            $table->foreign('document_id')->references('id')->on('ecommerce_store_needed_documents')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_store_documents');
        Schema::dropIfExists('ecommerce_store_owner_documents');
        Schema::dropIfExists('ecommerce_store_needed_documents');
        Schema::dropIfExists('ecommerce_store_owner_needed_documents');
    }
};
