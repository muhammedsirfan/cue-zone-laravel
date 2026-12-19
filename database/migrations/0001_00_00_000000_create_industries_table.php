<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform list of business types a vendor is onboarded under (laptop
        // repair, vehicle workshop, appliances…). Sorts before vendors, which
        // point here.
        Schema::create('industries', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->charset('ascii')->collation('ascii_general_ci')->unique();
            $table->string('name', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->tinyInteger('status')->default(1)->comment('1: Active, 0: Inactive')->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('industries');
    }
};
