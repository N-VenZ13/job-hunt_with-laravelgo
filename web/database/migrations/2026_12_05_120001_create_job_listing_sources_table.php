<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a job listing appears: one row per (source, external id).
     */
    public function up(): void
    {
        Schema::create('job_listing_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->constrained();
            $table->string('external_id');
            $table->text('url');
            // Original payload from the source, so listings can be re-normalized without refetching.
            $table->jsonb('raw')->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampsTz();

            // Upsert key for the fetcher. Also covers lookups by source_id.
            $table->unique(['source_id', 'external_id']);
            // PostgreSQL does not index foreign key columns automatically.
            $table->index('job_listing_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_listing_sources');
    }
};
