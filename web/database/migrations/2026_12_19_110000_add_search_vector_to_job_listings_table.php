<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The words of a listing, for full-text search. PostgreSQL computes the
     * column on every insert and update, so the fetcher does not know about it.
     *
     * - The weights (title A, company B, description C) let one column serve
     *   both searches: with and without the description.
     * - 'simple' keeps words as written. With 'english', "developer" and
     *   "development" become the same word and almost every listing matches.
     * - Slashes become spaces: PostgreSQL reads "PHP/Laravel" as a file path
     *   and would store it as one word that a search for "laravel" misses.
     */
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->tsvector('search_vector')->storedAs(<<<'SQL'
                setweight(to_tsvector('simple', replace(title, '/', ' ')), 'A') ||
                setweight(to_tsvector('simple', replace(company, '/', ' ')), 'B') ||
                setweight(to_tsvector('simple', replace(coalesce(description, ''), '/', ' ')), 'C')
                SQL);

            $table->index('search_vector', algorithm: 'gin');
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn('search_vector');
        });
    }
};
