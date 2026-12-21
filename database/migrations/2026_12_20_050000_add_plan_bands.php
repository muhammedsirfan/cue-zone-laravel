<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->json('staff_bands')->nullable();
            $table->unsignedInteger('included_minutes')->default(0);
            $table->unsignedInteger('included_chats')->default(0);
            $table->unsignedInteger('minute_cost')->default(1);
            $table->unsignedInteger('chat_cost')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['staff_bands', 'included_minutes', 'included_chats', 'minute_cost', 'chat_cost']));
    }
};
