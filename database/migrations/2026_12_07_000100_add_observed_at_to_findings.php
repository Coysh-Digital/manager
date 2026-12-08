<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table): void {
            // When the report behind the finding was made, which is not when the rule last ran.
            // Nullable and not backfilled: the next evaluation fills it, within the hour, and a
            // guess made here would be indistinguishable from an observation.
            $table->timestamp('observed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('findings', function (Blueprint $table): void {
            $table->dropColumn('observed_at');
        });
    }
};
