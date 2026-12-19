<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('temporary_files', function (Blueprint $table): void {
            $table->id();
            // Unique folder token that both names the on-disk temp directory
            // (`uploads/tmp/{folder}`) and identifies the upload to the form.
            $table->string('folder')->unique();
            // Original (sanitised) filename stored inside that folder.
            $table->string('filename');
            $table->foreignId('user_id')
                ->nullable()
                ->constrained()
                ->cascadeOnDelete();
            $table->timestamps();

            // `app:prune-temporary-files` sweeps `created_at < cutoff` daily.
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temporary_files');
    }
};
