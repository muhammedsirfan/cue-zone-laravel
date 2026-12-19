<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_uploads', function (Blueprint $table): void {
            $table->id();
            // The canonical `disk:path` reference, as persisted by the owning
            // record. Indexed because every lookup is by this value.
            $table->string('reference', 191)->unique();
            // The `config/uploads.php` type the file was promoted under.
            $table->string('type', 64);
            // Who promoted it. This is what scopes deletion: without it, an
            // author could paste another user's image URL into their own body,
            // save, then remove it, and delete a file belonging to someone else.
            $table->foreignId('user_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_uploads');
    }
};
