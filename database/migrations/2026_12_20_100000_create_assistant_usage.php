<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_chats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->uuid('session')->unique();
            $table->timestamp('created_at');
            $table->index(['vendor_id', 'created_at']);
        });
        Schema::create('agent_activity', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('key_id');
            $table->string('action', 60);
            $table->unsignedSmallInteger('status');
            $table->timestamp('created_at');
            $table->index(['vendor_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_activity');
        Schema::dropIfExists('assistant_chats');
    }
};
