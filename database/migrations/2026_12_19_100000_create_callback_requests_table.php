<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Call-back requests (SRS FR-AI-7): a customer asks the shop to ring them back,
 * from the QR status page today and from the AI voice agent later. Staff work
 * through the open ones and mark each done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('callback_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ticket_id');
            // Where the request came from: status_page now, voice_agent once AI voice is built.
            $table->string('source', 16)->default('status_page');
            $table->string('note', 500)->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vendor_id', 'handled_at']);
            $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('callback_requests');
    }
};
