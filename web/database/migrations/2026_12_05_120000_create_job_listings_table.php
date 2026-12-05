<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per unique vacancy. The same vacancy found on several sources
     * is stored once here and linked through job_listing_sources.
     */
    public function up(): void
    {
        Schema::create('job_listings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('company');

            // Raw location text as shown by the source ("Worldwide", "Jakarta, Indonesia"),
            // plus normalized parts used for filtering.
            $table->string('location')->nullable();
            $table->string('city')->nullable();
            $table->char('country_code', 2)->nullable();

            $table->enum('remote_type', ['remote', 'hybrid', 'onsite', 'unknown'])->default('unknown');
            $table->enum('level', ['intern', 'junior', 'mid', 'senior', 'lead', 'unknown'])->default('unknown');

            $table->bigInteger('salary_min')->nullable();
            $table->bigInteger('salary_max')->nullable();
            $table->char('salary_currency', 3)->nullable();
            $table->enum('salary_period', ['hour', 'month', 'year'])->nullable();

            // Plain text only; HTML is stripped by the fetcher to avoid XSS.
            $table->text('description')->nullable();

            // sha256 of normalized title + company, computed by the fetcher.
            $table->char('dedup_hash', 64)->unique();

            $table->timestampTz('posted_at')->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            // Set when no source lists the vacancy anymore. Rows are kept, not deleted.
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->index(['closed_at', 'posted_at']);
            $table->index('remote_type');
            $table->index('level');
            $table->index('country_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_listings');
    }
};
