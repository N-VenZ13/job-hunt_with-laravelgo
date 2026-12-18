<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Listings typed in by an admin, for local jobs no open source carries.
     * The website owns this table; the fetcher only reads it, like any other
     * source, and writes the cleaned up result to job_listings. That keeps
     * normalizing, tagging and dedup in one place.
     */
    public function up(): void
    {
        Schema::create('manual_listings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('company', 150);
            $table->string('location', 150);
            // NULL means the announcement does not say.
            $table->string('remote_type', 10)->nullable();
            $table->string('level', 10)->nullable();
            // Free text such as "Rp 5.000.000 - 7.000.000 / bulan", read by
            // the same parser as every other source.
            $table->string('salary', 100)->nullable();
            $table->text('description');
            // The original announcement, so applicants can check it is real.
            $table->text('url');
            // Nothing can be fetched again to see whether the job is still
            // open, so every listing must have an end.
            $table->timestampTz('expires_at')->index();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_listings');
    }
};
