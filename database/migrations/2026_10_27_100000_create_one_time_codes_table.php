<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('one_time_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('purpose', 64);
            $table->string('channel', 16);
            // HMACs with the app key: neither the address nor the code is readable from the table.
            $table->char('identifier_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('code_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            // The client address, an IPv6 one folded to its /64: the per-source send caps count it.
            $table->string('ip', 64)->nullable();
            $table->timestamps();

            $table->index(['identifier_hash', 'purpose']);
            $table->index(['identifier_hash', 'created_at']);
            $table->index(['ip', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('one_time_codes');
    }
};
