<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A file a token holder staged through the API and has not attached to a record yet.
     *
     * Staff stage in `temporary_files`, keyed on a `users` row. The owner here is
     * polymorphic so any token holder works, a customer now and a project's own
     * identity later. `uuid` is the `upload_token` the client submits with its form.
     */
    public function up(): void
    {
        Schema::create('api_uploads', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->morphs('owner');
            $table->string('type', 64);
            $table->string('disk', 32);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 127);
            $table->unsignedBigInteger('size');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_uploads');
    }
};
