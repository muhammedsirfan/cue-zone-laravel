<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2, vendor setup: branding, the vendor's own job roles and staff, and
 * service types with their custom fields. Every table is vendor-owned; a
 * child row reaches its parent through a composite (vendor_id, id) key, so the
 * database itself refuses a link across vendors.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('display_name')->nullable();
            $table->string('logo')->nullable();
            $table->char('brand_color', 7)->default('#1d4ed8');
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('tax_number', 64)->nullable();
            // Added to every estimate (VAT/GST). 0 means no tax.
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->string('ticket_terms', 2000)->nullable();
            // Ticket numbers read PREFIX-000001. Fixed once the first ticket is raised.
            $table->string('ticket_prefix', 6)->default('QZ');
            $table->timestamps();
        });

        Schema::create('vendor_roles', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('description', 255)->nullable();
            $table->json('permissions');
            $table->timestamps();

            $table->unique(['vendor_id', 'name']);
            $table->unique(['vendor_id', 'id']);
        });

        Schema::create('vendor_staff', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_role_id')->nullable();
            $table->string('job_title', 80)->nullable();
            $table->string('phone', 32)->nullable();
            $table->timestamps();

            $table->foreign(['vendor_id', 'vendor_role_id'])->references(['vendor_id', 'id'])->on('vendor_roles');
        });

        // What the shop services (Laptop repair, AC service…). The intake form, the
        // item identifier's label and the custom fields depend on it.
        Schema::create('service_types', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            // What the identifier of an item is called here: Serial number, IMEI, Plate number.
            $table->string('item_identifier_label', 60)->default('Serial number');
            $table->tinyInteger('status')->default(1)->comment('1: Active, 0: Inactive')->index();
            $table->timestamps();

            $table->unique(['vendor_id', 'key']);
            $table->unique(['vendor_id', 'id']);
        });

        // Extra questions on a ticket. No service type: the field is on every type.
        Schema::create('custom_fields', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('service_type_id')->nullable();
            $table->string('label', 120);
            // Stable key the stored values are filed under; never changes once
            // created, so renaming a label does not orphan old tickets' answers.
            $table->string('key', 64);
            $table->string('type', 16);
            $table->boolean('is_required')->default(false);
            // Shown to the customer on the tracking page.
            $table->boolean('is_public')->default(false);
            $table->json('options')->nullable();
            $table->string('help', 255)->nullable();
            $table->unsignedInteger('position')->default(0);
            // Archived fields leave new tickets but still show on old ones.
            $table->tinyInteger('status')->default(1)->comment('1: Active, 0: Archived');
            $table->timestamps();

            $table->unique(['vendor_id', 'service_type_id', 'key']);
            $table->foreign(['vendor_id', 'service_type_id'])->references(['vendor_id', 'id'])->on('service_types')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_fields');
        Schema::dropIfExists('service_types');
        Schema::dropIfExists('vendor_staff');
        Schema::dropIfExists('vendor_roles');
        Schema::dropIfExists('vendor_settings');
    }
};
