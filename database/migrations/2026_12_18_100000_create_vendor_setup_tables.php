<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2, vendor setup: branding, the vendor's own job roles and staff, and
 * service templates with their custom fields. Every table is vendor-owned; a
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

        Schema::create('service_templates', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->tinyInteger('status')->default(1)->comment('1: Active, 0: Inactive')->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['vendor_id', 'id']);
        });

        Schema::create('template_fields', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('service_template_id');
            $table->string('label', 120);
            // Stable key the stored values are filed under; never changes once
            // created, so renaming a label does not orphan old tickets' answers.
            $table->string('key', 64);
            $table->string('type', 16);
            $table->string('scope', 8);
            $table->boolean('is_required')->default(false);
            $table->json('options')->nullable();
            $table->string('help', 255)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['service_template_id', 'key']);
            $table->foreign(['vendor_id', 'service_template_id'])->references(['vendor_id', 'id'])->on('service_templates')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_fields');
        Schema::dropIfExists('service_templates');
        Schema::dropIfExists('vendor_staff');
        Schema::dropIfExists('vendor_roles');
        Schema::dropIfExists('vendor_settings');
    }
};
