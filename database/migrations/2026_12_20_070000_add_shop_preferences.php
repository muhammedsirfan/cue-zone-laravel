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
            $table->boolean('tracking_enabled')->default(true);
            $table->boolean('show_items')->default(true);
            $table->boolean('show_delivery')->default(true);
            $table->boolean('show_notes')->default(true);
            $table->string('website')->nullable();
        });
        Schema::table('service_types', fn (Blueprint $table) => $table->json('label_default')->nullable());
        Schema::table('industries', fn (Blueprint $table) => $table->json('starter')->nullable());
    }

    public function down(): void
    {
        Schema::table('service_types', fn (Blueprint $table) => $table->dropColumn('label_default'));
        Schema::table('industries', fn (Blueprint $table) => $table->dropColumn('starter'));
        Schema::table('vendor_settings', fn (Blueprint $table) => $table->dropColumn([
            'tracking_enabled', 'show_items', 'show_delivery', 'show_notes', 'website',
        ]));
    }
};
