<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_flows', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['code', 'version']);
            $table->index(['code', 'is_active']);
        });

        Schema::create('conversation_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained('conversation_flows')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('type', 32); // message|ask|validate|action|branch|end
            $table->text('prompt')->nullable();
            $table->string('template_name')->nullable();
            $table->json('validation_rules')->nullable();
            $table->string('next_step_key')->nullable();
            $table->string('action_code')->nullable();
            $table->json('action_config')->nullable();
            $table->json('branches')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['flow_id', 'key']);
            $table->index(['flow_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_steps');
        Schema::dropIfExists('conversation_flows');
    }
};
