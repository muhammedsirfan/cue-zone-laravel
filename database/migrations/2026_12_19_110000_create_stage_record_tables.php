<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What was found, quoted, agreed, done and handed over on a ticket (SRS
 * FR-TK-8 to FR-TK-11). Append-only: a correction is a new row and the newest
 * one counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        $record = function (string $name, Closure $columns): void {
            Schema::create($name, function (Blueprint $table) use ($columns): void {
                $table->id();
                $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
                $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('ticket_id');
                // The ticket's `stage_seq` when this was written.
                $table->unsignedInteger('stage_seq');
                $columns($table);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->nullable();

                $table->index(['ticket_id', 'id']);
                $table->unique(['vendor_id', 'id']);
                $table->foreign(['vendor_id', 'ticket_id'])->references(['vendor_id', 'id'])->on('tickets')->cascadeOnDelete();
            });
        };

        $record('inspections', function (Blueprint $table): void {
            $table->string('findings', 4000);
        });

        $record('estimates', function (Blueprint $table): void {
            $table->decimal('subtotal', 12, 2);
            // Copied from the shop's settings when the estimate is made.
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('notes', 1000)->nullable();
        });

        $record('estimate_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('estimate_id');
            $table->string('kind', 8);
            $table->string('description', 255);
            $table->decimal('quantity', 10, 2);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->foreign(['vendor_id', 'estimate_id'])->references(['vendor_id', 'id'])->on('estimates')->cascadeOnDelete();
        });

        $record('approvals', function (Blueprint $table): void {
            $table->unsignedBigInteger('estimate_id');
            $table->string('decision', 16);
            $table->string('decided_by_name', 160);
            $table->string('channel', 16);
            $table->string('reason', 500)->nullable();
            $table->foreign(['vendor_id', 'estimate_id'])->references(['vendor_id', 'id'])->on('estimates')->cascadeOnDelete();
        });

        $record('repair_entries', function (Blueprint $table): void {
            $table->string('notes', 4000);
        });

        $record('test_results', function (Blueprint $table): void {
            $table->string('outcome', 8);
            $table->string('notes', 2000)->nullable();
        });

        $record('handovers', function (Blueprint $table): void {
            $table->string('collected_by_name', 160);
            $table->decimal('amount_collected', 12, 2)->nullable();
            $table->string('notes', 2000)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['handovers', 'test_results', 'repair_entries', 'approvals', 'estimate_lines', 'estimates', 'inspections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
