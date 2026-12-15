<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bulk_import_batches')) {
            return;
        }

        Schema::create('bulk_import_batches', function (Blueprint $table) {
            $table->id();
            // grocery | pharmacy | food: which adapter reads the file.
            $table->string('module', 20);
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id')->nullable();
            // store = the branch's own portal or app, admin = an administrator acting for the branch.
            $table->string('actor', 10)->default('store');
            $table->string('original_name');
            $table->string('format', 8)->nullable();
            $table->string('file_path')->nullable();
            $table->string('mode', 16);
            $table->boolean('stop_on_error')->default(false);
            // queued, checking, previewed, confirmed, importing, completed, failed
            $table->string('status', 16)->default('queued');
            $table->unsignedInteger('progress_done')->default(0);
            $table->unsignedInteger('progress_total')->default(0);
            $table->json('summary')->nullable();
            // A capped sample of the per-product results; the full list of problems is in the report file.
            $table->json('rows')->nullable();
            $table->json('warnings')->nullable();
            $table->string('report_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['module', 'store_id', 'created_at'], 'bulk_batches_store_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_import_batches');
    }
};
