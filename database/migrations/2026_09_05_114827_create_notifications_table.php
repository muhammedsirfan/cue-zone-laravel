<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laravel's database notification channel, which backs the in-app
     * notification list.
     *
     * Push and email are both fire-and-forget: a notification the user was away
     * for is simply gone. This is the only record they can come back to.
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            // Laravel generates the key itself, so this is a plain uuid column
            // rather than the HasUuid route key the app's own models use.
            $table->char('id', 36)->charset('ascii')->collation('ascii_general_ci')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            // Every query is "this user's notifications, newest first", and the
            // unread badge adds `read_at IS NULL` to the same shape.
            $table->index(['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'notifications_owner_unread_index');

            // `notifications:prune` filters on created_at ALONE, and it is the fourth
            // column of the composite above — unreachable for that predicate. Without
            // this the nightly prune full-scanned the largest table in the app, once
            // per 1000-row chunk.
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
