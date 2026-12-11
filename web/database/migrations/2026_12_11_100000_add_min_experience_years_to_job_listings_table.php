<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Minimum years of experience the listing asks for, read by the Go
     * normalizer from the description ("2+ years", "minimal 3 tahun",
     * "fresh graduate" = 0). NULL when the text does not say.
     */
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->smallInteger('min_experience_years')->nullable()->after('level');
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn('min_experience_years');
        });
    }
};
