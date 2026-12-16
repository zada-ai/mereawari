<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_step_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_step_id')->constrained('conversation_steps')->cascadeOnDelete();
            $table->string('language', 16);
            $table->text('prompt')->nullable();
            $table->text('error_message')->nullable();
            $table->json('buttons')->nullable(); // [{id, title}] overrides, matched by id against action_config.buttons
            $table->timestamps();

            $table->unique(['conversation_step_id', 'language'], 'cst_translations_step_lang_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_step_translations');
    }
};
