<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->boolean('is_agent')->default(false)->after('status');
            $table->unsignedInteger('agent_id')->nullable()->after('is_agent');
        });

        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->unsignedInteger('handoff_agent_id')->nullable()->after('status');
            $table->timestamp('handoff_started_at')->nullable()->after('handoff_agent_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropColumn(['is_agent', 'agent_id']);
        });

        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->dropColumn(['handoff_agent_id', 'handoff_started_at']);
        });
    }
};
