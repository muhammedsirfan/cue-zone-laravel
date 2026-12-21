<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_settings', function (Blueprint $table): void {
            $table->boolean('voice_enabled')->default(false);
            $table->json('voice_languages')->nullable();
            $table->string('voice_greeting', 500)->nullable();
        });
        Schema::create('agent_api_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->char('digest', 64)->unique();
            $table->string('suffix', 6);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('call_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_api_key_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('external_id', 200)->nullable();
            $table->unique(['agent_api_key_id', 'external_id']);
            $table->string('channel', 12);
            $table->string('language', 5);
            $table->string('last_four', 4)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('outcome', 40)->nullable();
            $table->text('summary')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_sessions');
        Schema::dropIfExists('agent_api_keys');
        Schema::table('vendor_settings', function (Blueprint $table): void {
            $table->dropColumn(['voice_enabled', 'voice_languages', 'voice_greeting']);
        });
    }
};
