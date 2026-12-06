<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A saved search. The filter columns mirror the job list filters, so an
     * alert matches exactly what the list page would show for it.
     */
    public function up(): void
    {
        Schema::create('job_alerts', function (Blueprint $table) {
            $table->id();
            // PostgreSQL does not index foreign keys on its own, and "alerts of
            // this user" is the query every alert page runs.
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('keyword', 100)->nullable();
            $table->string('location', 100)->nullable();
            $table->string('remote_type', 10)->nullable();
            $table->string('level', 10)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alerts');
    }
};
