<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_campaigns', function (Blueprint $table): void {
            // Primary Fields
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->string('title');
            $table->text('body');

            // `title` and `body` above are the whole SHARED message. Everything
            // else — image, link, FCM data payload, email attachments — is
            // channel-specific and lives in `content`, so a new channel never
            // needs a new column.
            //
            // Channels this campaign sends on, and the fields each one needs
            // keyed by channel value (e.g. {"mail": {"subject": "..."}}).
            $table->json('channels');
            $table->json('content')->nullable();

            // What kind of message this is. A user's opt-out is (channel x
            // category), so a campaign must declare its category to be matched
            // against one. Security is non-optoutable, enforced in code.
            $table->string('category', 16);

            // Targeting mode plus the filter payload, stored verbatim so a
            // campaign records who it was aimed at even after users change.
            $table->string('audience', 16);
            $table->json('filters')->nullable();
            // Read as a value when sending, never filtered on in SQL, so it
            // carries no index.
            $table->string('topic', 64)->nullable();

            // Named `state`, not `status`: HasStatus owns a tinyint `status`.
            $table->string('state', 16);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_reason')->nullable();

            // Delivery counters. `recipients_count` is the channel-agnostic
            // audience size; sent/failed are roll-up SUMS of the per-channel
            // rows in `campaign_channel_deliveries`, denormalised here because
            // the list table sorts on them and the export reads them.
            $table->unsignedInteger('recipients_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);

            // `User` soft-deletes, so this FK's default RESTRICT can no longer be
            // tripped by deleting a creator, and campaigns stay attributable.
            $table->foreignId('created_by')->constrained('users');

            $table->timestamps();
            $table->softDeletes();

            // Soft-deleted, so `deleted_at IS NULL` is on every query and leads
            // These serve the filtered list screens. They do NOT serve the `-id`
            // default sort: after a ref match the remaining leaf order is the rest of
            // the composite, not `id`, so the unfiltered first page still filesorts.
            $table->index(['deleted_at', 'state', 'scheduled_at']);
            $table->index(['deleted_at', 'created_at']);
            $table->index(['deleted_at', 'audience']);
            $table->index(['deleted_at', 'category']);
            $table->index(['deleted_at', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_campaigns');
    }
};
