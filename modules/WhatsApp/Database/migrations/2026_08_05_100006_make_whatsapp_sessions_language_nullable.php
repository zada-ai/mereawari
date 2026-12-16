<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `language` used to default to 'en' for every session, which made it impossible to tell
     * "user never picked a language" apart from "user picked English". Drop the default and make
     * the column nullable (raw SQL to avoid a doctrine/dbal dependency), then clear existing rows
     * back to null so returning/idle sessions are routed through onboarding once.
     */
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_sessions')) {
            return;
        }

        DB::statement('ALTER TABLE whatsapp_sessions MODIFY language VARCHAR(16) NULL DEFAULT NULL');
        DB::table('whatsapp_sessions')->update(['language' => null]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('whatsapp_sessions')) {
            return;
        }

        DB::table('whatsapp_sessions')->whereNull('language')->update(['language' => 'en']);
        DB::statement("ALTER TABLE whatsapp_sessions MODIFY language VARCHAR(16) NOT NULL DEFAULT 'en'");
    }
};
