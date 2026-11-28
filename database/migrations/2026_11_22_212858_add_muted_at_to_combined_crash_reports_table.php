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
            $table->timestamp('muted_at')->nullable()->after('handled_version');
            $table->string('muted_by')->nullable()->after('muted_at');

            $table->index('muted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('combined_crash_reports', function (Blueprint $table) {
            $table->dropIndex(['muted_at']);
            $table->dropColumn(['muted_at', 'muted_by']);
        });
    }
};
