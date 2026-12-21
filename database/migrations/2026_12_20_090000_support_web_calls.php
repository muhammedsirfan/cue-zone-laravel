<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('ticket_id')->nullable()->index();
            $table->unsignedInteger('tracking_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('call_sessions', fn (Blueprint $table) => $table->dropColumn(['ticket_id', 'tracking_version']));
    }
};
