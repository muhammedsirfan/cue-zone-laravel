<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A user's opt-outs, one row per (channel, category) pair they have touched.
     *
     * Sparse by design: a MISSING row means subscribed, so nothing has to be
     * seeded when a user or a channel is added. `opted_out_at` is a nullable
     * timestamp rather than a boolean so a row also records *when* consent was
     * withdrawn, which platforms like WhatsApp require proof of.
     */
    public function up(): void
    {
        Schema::create('user_notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('channel', 16);
            $table->string('category', 16);
            $table->timestamp('opted_out_at')->nullable();

            $table->timestamps();

            // Upsert key for the settings page, and the lookup the send-path
            // opt-out subquery probes.
            $table->unique(['user_id', 'channel', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notification_preferences');
    }
};
