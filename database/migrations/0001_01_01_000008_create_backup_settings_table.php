<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            // daily | weekly | monthly
            $table->string('frequency')->default('daily');
            // 24h HH:MM the scheduled run fires at.
            $table->string('time', 5)->default('02:00');
            // 0 (Sunday) - 6 (Saturday), used when frequency = weekly.
            $table->unsignedTinyInteger('day_of_week')->nullable();
            // 1 - 28, used when frequency = monthly.
            $table->unsignedTinyInteger('day_of_month')->nullable();
            // Retention: delete backups older than this many days on cleanup.
            $table->unsignedInteger('keep_days')->default(7);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_settings');
    }
};
