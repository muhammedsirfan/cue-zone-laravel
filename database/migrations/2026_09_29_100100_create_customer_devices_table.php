<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The customer twin of `user_devices`, with the same columns so the push
     * transport treats both alike. No soft deletes for the same reason: a trashed
     * row would keep its `token_hash` occupying the unique index.
     */
    public function up(): void
    {
        Schema::create('customer_devices', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();

            // Client-generated install id; with customer_id it is the upsert key.
            $table->string('device_id');

            // MySQL cannot index a text column, so uniqueness goes through a hash.
            $table->text('token');
            $table->char('token_hash', 64)->charset('ascii')->collation('ascii_bin')->unique();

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

            $table->timestamp('last_used_at')->nullable()->index();
            $table->timestamp('token_refreshed_at')->nullable()->index();

            // Set when FCM reports the token invalid, excluding it from sends.
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason')->nullable();

            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 0: Inactive');
            $table->timestamps();

            $table->unique(['customer_id', 'device_id']);

            // Matches `pushable()` exactly, as on `user_devices`.
            $table->index(['status', 'push_enabled', 'failed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_devices');
    }
};
