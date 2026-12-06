<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether listings from this source may be sent in alert emails. Some
     * sources allow display on the site but not forwarding by email.
     *
     * Off by default: a new source is kept out of emails until someone has
     * checked its terms and switched it on in SourceSeeder. Forgetting the
     * seeder then means no emails, not emails that break a source's terms.
     */
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->boolean('allow_email')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->dropColumn('allow_email');
        });
    }
};
