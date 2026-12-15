<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_pricing_audits', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id')->index();
            $table->string('phase', 16); // eta | final
            $table->json('audit');
            $table->timestamps();

            $table->unique(['request_id', 'phase']);
            $table->foreign('request_id')->references('id')->on('requests')->onDelete('cascade');
        });

        Schema::create('request_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id')->index();
            $table->string('event', 64)->index();
            $table->string('actor_type', 32)->nullable(); // system|user|driver|admin|dispatcher
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();

            $table->foreign('request_id')->references('id')->on('requests')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_events');
        Schema::dropIfExists('request_pricing_audits');
    }
};
