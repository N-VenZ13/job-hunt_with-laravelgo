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
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            // Stable identifier the Go fetcher uses to pick the matching adapter.
            $table->string('key')->unique();
            $table->string('name');
            $table->enum('type', ['api', 'rss', 'ats', 'manual']);
            $table->string('base_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('last_fetched_at')->nullable();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};
