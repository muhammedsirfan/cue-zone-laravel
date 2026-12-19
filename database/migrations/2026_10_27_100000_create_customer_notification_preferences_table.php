<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A customer's switch for one (channel, category) pair, the customer twin of
     * `user_notification_preferences`.
     *
     * Sparse: a MISSING row means the default in `campaigns.customer_defaults`,
     * so nothing is seeded at sign-up. Unlike the staff table this stores the
     * choice itself (`enabled`), because marketing is opt-in for customers and a
     * missing row therefore cannot mean "yes". `changed_at` records when the
     * customer last decided, as proof of consent.
     */
    public function up(): void
    {
        Schema::create('customer_notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();

            $table->string('channel', 16);
            $table->string('category', 16);
            $table->boolean('enabled');
            $table->timestamp('changed_at');

            $table->timestamps();

            // Named by hand: the generated name is longer than MySQL's 64 characters.
            $table->unique(['customer_id', 'channel', 'category'], 'customer_notification_preferences_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notification_preferences');
    }
};
