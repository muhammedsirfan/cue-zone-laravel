<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            // Primary Fields
            $table->id();
            // Null for platform (Super Admin) users; set for every vendor user.
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            // Route key (see App\Traits\HasUuid). `ascii` keeps the unique index at
            // 36 bytes per entry instead of utf8mb4's 144, and every route-model
            // binding is a lookup on it. `ascii_general_ci` preserves the
            // case-insensitive matching utf8mb4_unicode_ci gave us.
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();

            // Details Fields
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            // Null for a user of a panel that signs in with an emailed code.
            $table->string('password')->nullable();
            $table->rememberToken();
            // Web language, one of `config('app.locales')`; null follows APP_LOCALE.
            $table->string('locale', 16)->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 0: Inactive');

            $table->timestamps();
            $table->softDeletes();

            // Distinct from `deleted_at`: a soft-deleted user still holds their
            // name and address, an erased one does not. Also the idempotency
            // guard for App\Support\Privacy\UserEraser.
            $table->timestamp('erased_at')->nullable()->index();

            // `User` soft-deletes, so every query carries `deleted_at IS NULL`.
            // Leading each composite with it lets one index satisfy the filter and
            // the ORDER BY together instead of falling back to a filesort. These
            // also cover a bare `deleted_at IS NULL` as a leftmost prefix, so no
            // standalone `deleted_at` index is needed.
            $table->index(['deleted_at', 'name']);
            $table->index(['deleted_at', 'created_at']);
            $table->index(['deleted_at', 'status']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table): void {
            // Session ids are 40 chars; 255 would make a 1020-byte clustered key.
            $table->string('id', 64)->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
