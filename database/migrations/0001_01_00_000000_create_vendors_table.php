<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Central table: a vendor is the tenant itself. Every vendor-owned table
        // carries a `vendor_id` pointing here (see App\Traits\BelongsToVendor).
        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();

            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status', 16)->default('active')->index();
            // Set only while suspended: `manual` (by the Super Admin) is never lifted
            // by the daily billing check; `non_payment` is, once a payment lands.
            $table->string('suspended_reason', 16)->nullable();
            $table->foreignId('industry_id')->nullable()->constrained()->nullOnDelete();

            // Business contact, used for billing reminders and receipts.
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address', 500)->nullable();

            // Defaults for the UAE launch market; India is the second market.
            $table->char('country_code', 2)->default('AE');
            $table->char('currency', 3)->default('AED');
            $table->string('timezone', 64)->default('Asia/Dubai');
            $table->string('locale', 16)->default('en');

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendors');
    }
};
