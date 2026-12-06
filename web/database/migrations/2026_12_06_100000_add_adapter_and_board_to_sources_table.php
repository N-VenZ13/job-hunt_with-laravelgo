<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `adapter` names the fetcher code that reads the source (remotive,
     * greenhouse, ...); `board` tells a shared adapter which company to read,
     * so one Greenhouse adapter can serve many companies.
     */
    public function up(): void
    {
        // Added as nullable first, filled for existing rows, then made required:
        // a NOT NULL column cannot be added to a table that already has rows.
        Schema::table('sources', function (Blueprint $table) {
            $table->string('adapter', 50)->nullable()->after('type');
            $table->string('board', 100)->nullable()->after('adapter');
        });

        DB::table('sources')->update(['adapter' => DB::raw('key')]);

        Schema::table('sources', function (Blueprint $table) {
            $table->string('adapter', 50)->nullable(false)->change();
            $table->unique(['adapter', 'board']);
        });
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->dropUnique(['adapter', 'board']);
            $table->dropColumn(['adapter', 'board']);
        });
    }
};
