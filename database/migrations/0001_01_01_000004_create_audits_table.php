<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $table = config('audit.drivers.database.table', 'audits');

        Schema::connection($connection)->create($table, function (Blueprint $table): void {

            $morphPrefix = config('audit.user.morph_prefix', 'user');

            $table->bigIncrements('id');
            $table->string($morphPrefix.'_type')->nullable();
            $table->unsignedBigInteger($morphPrefix.'_id')->nullable();
            $table->string('event', 32);
            // Written out rather than `morphs()` so the index below can carry
            // `created_at` as a third column instead of being a bare pair.
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            // longText, not text: the package serialises the full attribute diff
            // as JSON, and an auditable model with a longText column (Product's
            // `long_description`) overflows text's 64KB limit. Under MySQL strict
            // mode that is a hard error on save, not a silent truncation.
            $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable();
            $table->text('url')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 1023)->nullable();
            $table->string('tags')->nullable();
            $table->timestamps();

            $table->index([$morphPrefix.'_id', $morphPrefix.'_type']);
            // The log is read newest-first and pruned by age, so both the audit
            // table and `audits:prune` lean on this.
            $table->index('created_at');
            $table->index('event');
            // Exact-filtered in the audit log UI.
            $table->index('ip_address');
            // Per-record timeline (a model's own audit trail, newest first).
            $table->index(['auditable_type', 'auditable_id', 'created_at']);
        });
    }

    public function down(): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $table = config('audit.drivers.database.table', 'audits');

        Schema::connection($connection)->drop($table);
    }
};
