<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jadid_khata_connections')) {
            Schema::create('jadid_khata_connections', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('vertical', 32); // food_delivery | grocery | pharmacy | ecommerce
                $table->unsignedBigInteger('store_id');
                $table->string('jk_business_id', 64)->nullable();
                $table->string('jk_location_id', 64)->nullable();
                $table->string('api_key', 100)->unique();
                $table->text('webhook_secret');
                $table->string('jk_webhook_url', 500)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('auto_create_categories')->default(true);
                $table->timestamp('last_synced_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->unique(['vertical', 'store_id'], 'jk_conn_vertical_store_unique');
            });
        }

        if (! Schema::hasTable('jadid_khata_id_maps')) {
            Schema::create('jadid_khata_id_maps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('connection_id')
                    ->constrained('jadid_khata_connections')
                    ->cascadeOnDelete();
                $table->string('entity_type', 32); // category | product | variant | order
                $table->string('jk_id', 100);
                $table->unsignedBigInteger('local_id');
                $table->string('sku', 120)->nullable();
                $table->timestamps();

                $table->unique(['connection_id', 'entity_type', 'jk_id'], 'jk_map_conn_entity_jk_unique');
                $table->index(['connection_id', 'entity_type', 'local_id'], 'jk_map_conn_entity_local_idx');
            });
        }

        if (! Schema::hasTable('jadid_khata_sync_logs')) {
            Schema::create('jadid_khata_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('connection_id')
                    ->nullable()
                    ->constrained('jadid_khata_connections')
                    ->cascadeOnDelete();
                $table->string('direction', 16)->default('inbound'); // inbound | outbound
                $table->string('action', 64);
                $table->string('status', 20)->default('success'); // success | partial | failed
                $table->unsignedInteger('processed_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->text('summary')->nullable();
                $table->json('payload_meta')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['connection_id', 'created_at'], 'jk_logs_conn_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jadid_khata_sync_logs');
        Schema::dropIfExists('jadid_khata_id_maps');
        Schema::dropIfExists('jadid_khata_connections');
    }
};
