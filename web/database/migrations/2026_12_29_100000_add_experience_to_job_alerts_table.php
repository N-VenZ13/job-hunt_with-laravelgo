<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The visitor's years of experience, as the job list has it in its URL:
     * "0" to "8", or "unknown" for listings that do not say. Text because of
     * that last one; NULL means any experience, which is what alerts saved
     * before this column keep doing.
     */
    public function up(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->string('experience', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->dropColumn('experience');
        });
    }
};
