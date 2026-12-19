<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform billing (SRS FR-PL): plans, offers, one subscription per vendor and
 * its payments. Phase 1 records payments by hand; `method` and
 * `gateway_reference` leave room for the payment gateway without touching
 * existing rows. Billing is monthly only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->decimal('monthly_price', 12, 2);
            $table->char('currency', 3)->default('AED');
            $table->unsignedInteger('max_users');
            $table->unsignedInteger('max_roles');
            $table->unsignedInteger('trial_days')->default(0);
            $table->json('features')->nullable();
            $table->tinyInteger('status')->default(1)->comment('1: Active, 0: Inactive')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('discount_type', 16);
            $table->decimal('value', 12, 2);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->tinyInteger('status')->default(1)->comment('1: Active, 0: Inactive')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
            // The charge agreed at onboarding; a later plan price change does not move it.
            $table->decimal('monthly_amount', 12, 2);
            $table->char('currency', 3);
            $table->date('starts_on');
            $table->date('trial_ends_on')->nullable();
            // The next due date: paid up until the day before.
            $table->date('renews_on')->index();
            $table->unsignedTinyInteger('grace_days')->default(7);
            // Last reminder sent, so the daily check never repeats one.
            $table->string('last_alert', 24)->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_number', 32)->unique();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->date('paid_on')->index();
            $table->string('method', 24);
            $table->string('reference', 120)->nullable();
            $table->string('gateway_reference', 191)->nullable();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('offers');
        Schema::dropIfExists('plans');
    }
};
