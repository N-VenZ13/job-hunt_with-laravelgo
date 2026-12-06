<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which listing was already emailed for which alert, so a listing is
     * never sent twice for the same alert, even if a queued job runs again.
     */
    public function up(): void
    {
        Schema::create('job_alert_deliveries', function (Blueprint $table) {
            $table->id();
            // Bookkeeping only: it goes away with the alert or the listing.
            $table->foreignId('job_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_listing_id')->index()->constrained()->cascadeOnDelete();
            $table->timestampTz('sent_at');

            // Also the index for "already sent for this alert?" (leftmost column).
            $table->unique(['job_alert_id', 'job_listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alert_deliveries');
    }
};
