<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An optional technology filter on an alert.
     *
     * Deleting a tag that an alert uses is refused. Setting the column to
     * NULL instead would turn a tag-only alert into one without any filter,
     * which matches, and emails, every new listing.
     */
    public function up(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->foreignId('tag_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('job_alerts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tag_id');
        });
    }
};
