<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->integer('credits');
            $table->string('kind', 24);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at');
            $table->index(['vendor_id', 'id']);
        });
        Schema::table('call_sessions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('reserved_minutes')->default(0);
            $table->unsignedTinyInteger('included_reservation')->default(0);
            $table->unsignedInteger('minute_cost')->default(1);
            $table->unsignedInteger('provider_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('call_sessions', fn (Blueprint $table) => $table->dropColumn(['reserved_minutes', 'included_reservation', 'minute_cost', 'provider_seconds']));
        Schema::dropIfExists('voice_ledger');
    }
};
