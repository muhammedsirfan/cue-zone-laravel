<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_settings', function (Blueprint $table): void {
            $table->boolean('invoices_enabled')->default(false);
        });

        Schema::create('customer_invoices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('ticket_id');
            $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets')->restrictOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->unique(['vendor_id', 'sequence']);
            // Cancelled rows have a NULL slot so a replacement can be issued.
            $table->boolean('active')->nullable()->default(true);
            $table->unique(['ticket_id', 'active']);
            $table->string('number');
            $table->json('document');
            $table->decimal('total', 18, 2);
            $table->unsignedBigInteger('issued_by');
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_invoices');
        Schema::table('vendor_settings', fn (Blueprint $table) => $table->dropColumn('invoices_enabled'));
    }
};
