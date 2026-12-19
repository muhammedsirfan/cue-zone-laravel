<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A named filter, tab, sort and layout a user saved for one table.
     *
     * `panel` is stamped from the owner's panel on write and never taken from the
     * request: it is what keeps a shared view inside the panel it was made in.
     */
    public function up(): void
    {
        Schema::create('saved_table_views', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('panel', 32);
            $table->string('table_key', 120);
            $table->string('name', 60);
            $table->json('state');
            $table->boolean('is_shared')->default(false);

            $table->timestamps();

            $table->unique(['user_id', 'panel', 'table_key', 'name']);
            $table->index(['panel', 'table_key', 'is_shared']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_table_views');
    }
};
