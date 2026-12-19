<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `DELETE me` only asks. Erasure can be overridden by retention duties, so
     * an operator runs `customers:erase` after deciding the obligation has
     * expired; this table is the queue that command works through.
     */
    public function up(): void
    {
        Schema::create('customer_erasure_requests', function (Blueprint $table): void {
            $table->id();
            // A soft delete never fires the cascade, so the row survives the
            // erasure itself and shows the request was honoured.
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('pending')->index();
            $table->timestamp('requested_at');
            $table->timestamp('processed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_erasure_requests');
    }
};
