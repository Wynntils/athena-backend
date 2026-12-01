<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('combined_crash_reports', function (Blueprint $table) {
            $table->jsonb('merged_combine_hashes')->nullable()->after('combine_hash');
            $table->timestamp('spike_alerted_at')->nullable()->after('comments');
        });

        Schema::table('crash_reports', function (Blueprint $table) {
            $table->boolean('manually_grouped')->default(false)->after('combined_crash_report_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('crash_reports', function (Blueprint $table) {
            $table->dropColumn('manually_grouped');
        });

        Schema::table('combined_crash_reports', function (Blueprint $table) {
            $table->dropColumn(['merged_combine_hashes', 'spike_alerted_at']);
        });
    }
};
