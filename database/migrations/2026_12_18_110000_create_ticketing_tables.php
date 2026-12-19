<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ticketing. A customer has many tickets; a ticket has one or more items (the
 * things brought in) and two signed links: the customer's tracking link and the
 * scan link on its label. All vendor-owned, linked through composite
 * (vendor_id, id) keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Per-vendor running numbers (QZ-000001), taken under a row lock.
        Schema::create('vendor_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 16);
            $table->unsignedBigInteger('last_value')->default(0);
            $table->unique(['vendor_id', 'name']);
        });

        Schema::create('vendor_customers', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 32);
            $table->string('email')->nullable();
            $table->string('preferred_language', 8)->default('en');
            $table->string('notes', 1000)->nullable();
            // Whether calls with this customer may be recorded, and when they said so.
            $table->boolean('recording_consent')->default(false);
            $table->timestamp('recording_consent_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['vendor_id', 'phone']);
            $table->unique(['vendor_id', 'id']);
            $table->index(['vendor_id', 'name']);
        });

        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('number', 16);
            $table->unsignedBigInteger('vendor_customer_id');
            $table->unsignedBigInteger('service_type_id');
            $table->string('status', 24)->index();
            // Counts stage moves. A repair entry, test result or handover only satisfies a
            // guard if it was written since the ticket last entered its stage.
            $table->unsignedInteger('stage_seq')->default(1);
            // Optimistic lock: a form shown before someone else's change is refused.
            $table->unsignedInteger('version')->default(1);
            $table->string('priority', 8)->default('normal');
            $table->boolean('on_hold')->default(false);
            $table->string('hold_reason', 24)->nullable();
            $table->string('hold_note', 500)->nullable();
            $table->timestamp('hold_since')->nullable();
            $table->string('resolution', 24)->nullable();
            // Copies of the first item (and the first problem given), for lists, search and labels.
            $table->string('problem', 4000);
            $table->string('item_summary', 255)->default('');
            $table->string('item_identifier', 80)->nullable();
            $table->json('custom_fields')->nullable();
            // Raising a version revokes the links signed with the old one.
            $table->unsignedInteger('scan_version')->default(1);
            $table->unsignedInteger('tracking_version')->default(1);
            $table->timestamp('tracking_revoked_at')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Copies of the latest estimate total and the amount charged at handover, for lists and reports.
            $table->decimal('estimated_cost', 12, 2)->nullable();
            $table->decimal('final_amount', 12, 2)->nullable();
            $table->date('expected_delivery_on')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['vendor_id', 'number']);
            $table->unique(['vendor_id', 'id']);
            $table->index(['vendor_id', 'status']);
            $table->index(['vendor_id', 'assigned_to']);
            $table->index(['vendor_id', 'item_identifier']);
            $table->foreign(['vendor_id', 'vendor_customer_id'])->references(['vendor_id', 'id'])->on('vendor_customers');
            $table->foreign(['vendor_id', 'service_type_id'])->references(['vendor_id', 'id'])->on('service_types');
        });

        // What the customer brought in. Editable until the repair starts; removable
        // until the estimate. Positions are never reused, so a removed item keeps its place.
        Schema::create('ticket_items', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ticket_id');
            $table->unsignedSmallInteger('position');
            $table->string('item_type', 80);
            $table->string('brand', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('identifier', 80)->nullable();
            $table->json('accessories')->nullable();
            $table->string('condition_notes', 2000)->nullable();
            $table->string('problem', 4000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['ticket_id', 'position']);
            $table->index(['vendor_id', 'identifier']);
            $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets')->cascadeOnDelete();
        });

        Schema::create('ticket_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ticket_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 24);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->string('note', 2000)->nullable();
            // A note the customer may read on the QR status page (SRS FR-TK-6). Internal by default.
            $table->boolean('is_public')->default(false);
            $table->json('data')->nullable();
            // Set by a client that may retry a move; the same key never moves a ticket twice.
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['ticket_id', 'id']);
            $table->unique(['ticket_id', 'idempotency_key']);
            $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('ticket_items');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('vendor_customers');
        Schema::dropIfExists('vendor_sequences');
    }
};
