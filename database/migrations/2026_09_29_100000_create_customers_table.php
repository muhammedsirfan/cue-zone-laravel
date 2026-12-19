<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mobile customers are a separate identity from dashboard `users`: an email
     * may exist in both tables, so neither table's unique index may see the other.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 0: Disabled');
            // Taken from Accept-Language at login, so server-side messages can match the app.
            $table->string('locale', 16)->nullable();
            $table->timestamp('erased_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Its own table because the broker keys rows BY email, and the same
        // address may belong to a staff user at the same moment.
        Schema::create('customer_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::dropIfExists('customers');
    }
};
