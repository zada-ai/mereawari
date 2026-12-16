<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->nullable()->constrained('whatsapp_sessions')->nullOnDelete();
            $table->foreignId('whatsapp_account_id')->nullable()->constrained('whatsapp_accounts')->nullOnDelete();
            $table->string('direction', 16); // inbound|outbound
            $table->string('type', 32)->default('text');
            $table->string('wamid')->nullable();
            $table->string('from_phone', 32)->nullable();
            $table->string('to_phone', 32)->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 32)->default('received'); // received|queued|sent|delivered|read|failed|skipped
            $table->text('error')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('wamid');
            $table->index(['session_id', 'created_at']);
            $table->index(['direction', 'status']);
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('language', 16)->default('en');
            $table->string('category', 64)->nullable();
            $table->text('body')->nullable();
            $table->json('components')->nullable();
            $table->string('status', 32)->default('draft'); // draft|approved|rejected|paused
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['name', 'language']);
        });

        Schema::create('conversation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->nullable()->constrained('whatsapp_sessions')->nullOnDelete();
            $table->string('level', 16)->default('info');
            $table->string('event', 64);
            $table->json('context')->nullable();
            $table->timestamps();

            $table->index(['session_id', 'created_at']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_logs');
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('whatsapp_messages');
    }
};
