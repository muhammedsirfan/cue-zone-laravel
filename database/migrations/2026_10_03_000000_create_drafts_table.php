<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A form the user started and did not finish, server-side.
     *
     * Held here rather than in the browser's storage because a draft of a form
     * can carry personal data: it survives the tab closing, the laptop being
     * lost, and answering an access request after erasure.
     */
    public function up(): void
    {
        Schema::create('drafts', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('form_key', 100);
            $table->json('payload');

            $table->timestamps();

            $table->unique(['user_id', 'form_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drafts');
    }
};
