<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_channel_deliveries', function (Blueprint $table): void {
            $table->unsignedInteger('pending_count')->default(0)->after('failed_count');
            $table->unsignedBigInteger('resume_after_id')->nullable()->after('pending_count');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_channel_deliveries', function (Blueprint $table): void {
            $table->dropColumn(['pending_count', 'resume_after_id']);
        });
    }
};
