<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_account_id')->nullable()->constrained('whatsapp_accounts')->nullOnDelete();
            $table->string('phone', 32);
            $table->unsignedInteger('user_id')->nullable();
            $table->string('language', 16)->default('en');
            $table->string('status', 32)->default('open'); // open|idle|closed|human_handoff
            $table->foreignId('current_flow_id')->nullable()->constrained('conversation_flows')->nullOnDelete();
            $table->foreignId('current_step_id')->nullable()->constrained('conversation_steps')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['phone', 'status']);
            $table->index(['status', 'last_message_at']);
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('conversation_variables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('whatsapp_sessions')->cascadeOnDelete();
            $table->string('key', 64);
            $table->json('value')->nullable();
            $table->string('type', 32)->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_variables');
        Schema::dropIfExists('whatsapp_sessions');
    }
};
