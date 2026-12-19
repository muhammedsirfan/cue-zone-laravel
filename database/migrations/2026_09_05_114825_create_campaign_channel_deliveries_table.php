<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per channel a campaign sends on. A campaign can be sent on mail
     * and failed on push at the same time, so there is no single correct scalar
     * state; `notification_campaigns.state` is only the roll-up of these.
     *
     * No soft deletes: rows belong to their campaign. The cascade is declared for integrity, but the campaign soft-deletes, so in practice it never fires and these rows outlive it.
     */
    public function up(): void
    {
        Schema::create('campaign_channel_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')
                ->constrained('notification_campaigns')
                ->cascadeOnDelete();

            $table->string('channel', 16);
            $table->string('state', 16);

            // How many of the audience this channel could actually reach —
            // devices for push, addressable users for mail.
            $table->unsignedInteger('reachable_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->text('failure_reason')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            // Also the idempotency key: a retry finds the existing row and skips
            // a channel already marked sent, so one channel failing can never
            // re-send on the channels that succeeded.
            $table->unique(['campaign_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_channel_deliveries');
    }
};
