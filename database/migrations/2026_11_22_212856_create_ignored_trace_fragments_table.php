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
        Schema::create('ignored_trace_fragments', function (Blueprint $table) {
            $table->id();
            $table->string('fragment')->unique();
            $table->string('reason')->nullable();
            $table->string('created_by')->nullable();
            $table->unsignedInteger('ignored_count')->default(0);
            $table->timestamp('last_ignored_at')->nullable();
            $table->timestamps();
        });

        DB::table('ignored_trace_fragments')->insert([
            'fragment' => 'com.moonsworth',
            'reason' => 'Lunar Client crashes we cannot fix',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ignored_trace_fragments');
    }
};
