<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A user's tracker: one row per user and job, from "saved" to the final
     * answer. A bookmark is simply the "saved" status.
     */
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Restrict: job_listings belong to the Go fetcher, which only marks
            // them closed. If a cleanup ever deletes old listings, the database
            // refuses to drop the ones users are tracking instead of silently
            // deleting their notes. Indexed so that check stays fast.
            $table->foreignId('job_listing_id')->index()->constrained()->restrictOnDelete();
            // Listed here rather than read from the PHP enum, so this migration
            // keeps creating the same table even if the enum changes later.
            $table->enum('status', ['saved', 'applied', 'interview', 'offer', 'rejected'])->default('saved');
            $table->text('notes')->nullable();
            $table->timestampsTz();

            // Saving the same job twice must not create a second row. The
            // index also serves "applications of this user" (leftmost column).
            $table->unique(['user_id', 'job_listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
