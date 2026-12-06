<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The database server's own time zone (Asia/Bangkok on the development
 * machine) must not shift what Laravel writes. The test is only meaningful
 * on a server that is not on UTC, which is the case it guards against.
 */
class DatabaseTimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_connection_uses_utc(): void
    {
        $this->assertSame('UTC', DB::selectOne('show timezone')->TimeZone);
    }

    public function test_a_saved_timestamp_is_the_moment_it_was_written(): void
    {
        $application = JobApplication::factory()->create();

        // Compared inside PostgreSQL, against its own clock.
        $drift = DB::selectOne(
            'select abs(extract(epoch from now() - updated_at)) as seconds from applications where id = ?',
            [$application->id],
        )->seconds;

        $this->assertLessThan(60, (float) $drift, "updated_at is {$drift} seconds away from the database clock");
        $this->assertLessThan(60, abs($application->fresh()->updated_at->diffInSeconds(now())));
    }
}
