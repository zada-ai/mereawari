<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mereswari_connections')) {
            Schema::create('mereswari_connections', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id')->index();
                $table->unsignedInteger('location_id')->nullable();
                $table->string('api_base_url', 500)->default('https://business.mereswari.com/api/v1/integrations/jadid-khata');
                $table->string('api_key', 150);
                $table->text('webhook_secret');
                $table->boolean('is_active')->default(true);
                $table->boolean('auto_sync_enabled')->default(true);
                $table->timestamp('last_synced_at')->nullable();
                $table->text('last_status')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'location_id'], 'ms_conn_biz_loc_unique');
            });
        }

        if (! Schema::hasTable('mereswari_order_receipts')) {
            Schema::create('mereswari_order_receipts', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id')->index();
                $table->unsignedBigInteger('connection_id')->nullable();
                $table->string('mereswari_order_id', 100);
                $table->string('vertical', 32)->nullable();
                $table->unsignedInteger('transaction_id')->nullable();
                $table->string('status', 32)->default('received');
                $table->json('payload')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'mereswari_order_id'], 'ms_order_biz_order_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mereswari_order_receipts');
        Schema::dropIfExists('mereswari_connections');
    }
};
