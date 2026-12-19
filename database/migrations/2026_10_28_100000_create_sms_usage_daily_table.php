<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily SMS counters: one row per (business day, source, outcome). Counts
     * only, so there is no number, text or recipient here to erase. The caps
     * read these sums, and a usage page can chart them.
     */
    public function up(): void
    {
        Schema::create('sms_usage_daily', function (Blueprint $table): void {
            $table->id();
            // The business day in `app.display_timezone`, not UTC.
            $table->date('date');
            $table->string('source', 32);
            $table->string('status', 16);
            $table->unsignedInteger('messages')->default(0);
            $table->unsignedInteger('segments')->default(0);
            $table->timestamps();

            $table->unique(['date', 'source', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_usage_daily');
    }
};
