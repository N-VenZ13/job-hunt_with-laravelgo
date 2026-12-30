<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Companies send one posting per office. The fetcher numbers the postings
     * of a listing from 0, the one for Indonesia first, so the website knows
     * which one to link to.
     */
    public function up(): void
    {
        Schema::table('job_listing_sources', function (Blueprint $table) {
            $table->smallInteger('position')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('job_listing_sources', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
