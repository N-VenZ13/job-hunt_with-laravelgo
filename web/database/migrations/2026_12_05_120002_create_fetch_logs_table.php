<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per fetch attempt of a single source. Written by the fetcher only.
     */
    public function up(): void
    {
        Schema::create('fetch_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['success', 'failed']);
            $table->integer('fetched_count')->default(0);
            $table->integer('created_count')->default(0);
            $table->integer('updated_count')->default(0);
            $table->integer('duration_ms');
            $table->text('error')->nullable();
            $table->timestampTz('started_at');

            // "Latest runs per source" for the health dashboard.
            $table->index(['source_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fetch_logs');
    }
};
