<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * No soft deletes: a trashed row would keep its `token_hash` occupying the
     * unique index, so re-registering the same browser would collide with an
     * invisible row.
     */
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $table): void {
            // Primary Fields
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Client-generated device identifier; with user_id it is the upsert
            // key. Never queried on its own, so the composite unique below is the
            // only index it needs.
            $table->string('device_id');

            // MySQL cannot index a text column, so uniqueness goes through a hash.
            // The hash is lowercase sha256 hex, so `ascii_bin` is both correct and
            // a quarter the index width of utf8mb4.
            $table->text('token');
            $table->char('token_hash', 64)->charset('ascii')->collation('ascii_bin')->unique();

            // Details Fields. `platform` and `app_version` are exact-filtered AND
            // sorted, so their indexes are genuinely reachable.
            $table->string('platform', 16)->index();
            $table->string('app_version', 24)->nullable()->index();
            $table->string('device_name', 128)->nullable();
            $table->string('device_model', 128)->nullable();
            $table->string('os_version', 32)->nullable();
            $table->string('browser', 64)->nullable();
            $table->string('locale', 10)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->string('ip_address', 45)->nullable();

            // Our record of the topics this device should be subscribed to.
            $table->json('topics')->nullable();

            // User-facing mute, independent of the admin-facing `status` column.
            $table->boolean('push_enabled')->default(true);

            // last_used_at is liveness (bumped by the heartbeat); token_refreshed_at
            // is when the client last re-asserted the token, which pruning keys on.
            // Both are sorted and date-range filtered.
            $table->timestamp('last_used_at')->nullable()->index();
            $table->timestamp('token_refreshed_at')->nullable()->index();

            // Set when FCM reports the token invalid, excluding it from sends.
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason')->nullable();

            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 0: Inactive');
            $table->timestamps();

            $table->unique(['user_id', 'device_id']);

            // Matches scopePushable() exactly. `status`, `push_enabled` and
            // `failed_at` are 2-value or mostly-NULL, so as three separate indexes
            // the optimizer could only ever pick one of them; as one composite they
            // resolve the whole predicate. This table takes an UPDATE on every app
            // foreground heartbeat, so index count is a real write cost here.
            $table->index(['status', 'push_enabled', 'failed_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_devices');
    }
};
