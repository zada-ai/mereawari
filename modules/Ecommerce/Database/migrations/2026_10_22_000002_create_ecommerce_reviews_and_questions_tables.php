<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reviews (verified purchase only: one per delivered order line), a single public seller reply each, reports, and
 * product Q&A. Product and store keep a denormalised average and count (recounted in the same transaction as every
 * change, and checked by ecommerce:health).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_sub_order_item_id')->unique();
            $table->unsignedBigInteger('ecommerce_product_id')->index();
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->unsignedInteger('user_id')->index();
            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body')->nullable();
            $table->json('photos')->nullable();
            $table->string('status', 12)->default('published'); // published | flagged | hidden
            $table->string('hidden_reason')->nullable();
            $table->unsignedInteger('hidden_by')->nullable();
            $table->unsignedInteger('report_count')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['ecommerce_product_id', 'status', 'id'], 'ecom_rev_product_idx');
            $table->index(['ecommerce_store_id', 'status'], 'ecom_rev_store_idx');
        });

        Schema::create('ecommerce_review_replies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_review_id')->unique();
            $table->unsignedBigInteger('ecommerce_store_id');
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ecommerce_review_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_review_id');
            $table->unsignedInteger('user_id');
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['ecommerce_review_id', 'user_id'], 'ecom_rev_report_uq');
        });

        Schema::create('ecommerce_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_product_id');
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->unsignedInteger('user_id')->index();
            $table->string('question', 500);
            $table->string('answer', 1000)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->string('status', 12)->default('published'); // published | hidden
            $table->timestamps();

            $table->index(['ecommerce_product_id', 'status', 'answered_at'], 'ecom_q_product_idx');
        });

        Schema::table('ecommerce_products', function (Blueprint $table) {
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_products', function (Blueprint $table) {
            $table->dropColumn(['rating_avg', 'rating_count']);
        });
        Schema::dropIfExists('ecommerce_questions');
        Schema::dropIfExists('ecommerce_review_reports');
        Schema::dropIfExists('ecommerce_review_replies');
        Schema::dropIfExists('ecommerce_reviews');
    }
};
