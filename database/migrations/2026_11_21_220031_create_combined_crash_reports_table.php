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
        Schema::create('combined_crash_reports', function (Blueprint $table) {
            $table->id();
            $table->string('combine_hash')->unique();
            $table->boolean('handled')->default(false);
            $table->string('handled_version')->nullable();
            $table->jsonb('comments')->nullable();
            $table->timestamps();

            $table->index('handled');
            $table->index('updated_at');
        });

        Schema::table('crash_reports', function (Blueprint $table) {
            $table->foreignId('combined_crash_report_id')
                ->nullable()
                ->after('id')
                ->constrained('combined_crash_reports')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('crash_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('combined_crash_report_id');
        });

        Schema::dropIfExists('combined_crash_reports');
    }
};
