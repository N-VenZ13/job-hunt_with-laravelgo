<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The kind of failure (timeout, rate_limited, bad_response, ...), set by
     * the Go fetcher from the error's type. The public status page shows only
     * this; the full message in `error` can contain internal details.
     *
     * A plain string rather than an enum: the fetcher may learn a new kind
     * before the website has a label for it, and a CHECK constraint would
     * then make it lose the whole log row.
     */
    public function up(): void
    {
        Schema::table('fetch_logs', function (Blueprint $table) {
            $table->string('error_kind', 30)->nullable()->after('error');
        });
    }

    public function down(): void
    {
        Schema::table('fetch_logs', function (Blueprint $table) {
            $table->dropColumn('error_kind');
        });
    }
};
