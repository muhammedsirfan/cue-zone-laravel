<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('ticket_id');
            $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->unsignedInteger('tracking_version');
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->text('body');
            $table->timestamps();
            $table->index(['ticket_id', 'tracking_version', 'id']);
        });
        Schema::create('platform_issues', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('component', 80);
            $table->string('code', 80);
            $table->timestamp('created_at');
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->index(['resolved_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_issues');
        Schema::dropIfExists('ticket_messages');
    }
};
