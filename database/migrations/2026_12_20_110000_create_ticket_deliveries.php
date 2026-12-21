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
            $table->boolean('email_updates')->default(true);
            $table->boolean('sms_updates')->default(true);
            $table->boolean('all_steps')->default(false);
        });
        Schema::create('ticket_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ticket_id');
            $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->string('event_key', 100);
            $table->string('channel', 10);
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['ticket_id', 'event_key', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_deliveries');
        Schema::table('vendor_settings', fn (Blueprint $table) => $table->dropColumn(['email_updates', 'sms_updates', 'all_steps']));
    }
};
