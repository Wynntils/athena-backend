<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('combined_crash_reports', function (Blueprint $table) {
            $table->timestamp('handled_at')->nullable()->after('handled_version');

            $table->index('handled_at');
        });

        // Reports handled before this column existed get a full retention period from now instead of being pruned at once.
        DB::table('combined_crash_reports')->whereRaw('handled = true')->update(['handled_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('combined_crash_reports', function (Blueprint $table) {
            $table->dropIndex(['handled_at']);
            $table->dropColumn('handled_at');
        });
    }
};
