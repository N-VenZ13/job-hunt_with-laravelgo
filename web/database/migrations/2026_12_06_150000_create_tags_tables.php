<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Technology tags detected from a listing's title and description.
     * Both tables are written by the Go fetcher: it keeps `tags` in step with
     * the dictionary in its code and replaces a listing's tags on every save.
     */
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->string('name', 50);
            $table->enum('category', ['language', 'framework', 'database', 'cloud', 'tool']);
            $table->timestampsTz();
        });

        Schema::create('job_listing_tags', function (Blueprint $table) {
            $table->foreignId('job_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();

            // One row per pair. The primary key also serves "tags of this
            // listing"; the second index serves the stats ("listings per tag").
            $table->primary(['job_listing_id', 'tag_id']);
            $table->index('tag_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_listing_tags');
        Schema::dropIfExists('tags');
    }
};
