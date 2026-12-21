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
            $table->boolean('bookings_enabled')->default(false);
            $table->json('step_names')->nullable();
            $table->json('label_sizes')->nullable();
            $table->boolean('chat_enabled')->default(false);
        });
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->unique(['vendor_id', 'sequence']);
            $table->string('name', 120);
            $table->string('phone', 32);
            $table->string('email')->nullable();
            $table->text('problem');
            $table->string('address')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('status')->default('new');
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets');
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::table('vendor_settings', function (Blueprint $table): void {
            $table->dropColumn(['bookings_enabled', 'step_names', 'label_sizes', 'chat_enabled']);
        });
    }
};
