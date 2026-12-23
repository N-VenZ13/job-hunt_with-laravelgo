<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\Source;
use App\Queries\SourceHealth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SourceStatusPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00:00', 'UTC'));
    }

    /**
     * A fetch_logs row as the Go fetcher writes it.
     */
    private function log(Source $source, string $hoursAgo, string $status = 'success', ?string $kind = null, int $durationMs = 1000, ?string $error = null): void
    {
        $startedAt = now()->subHours((float) $hoursAgo);
        DB::table('fetch_logs')->insert([
            'source_id' => $source->id,
            'status' => $status,
            'fetched_count' => $status === 'success' ? 10 : 0,
            'duration_ms' => $durationMs,
            'error' => $error ?? ($status === 'failed' ? 'fetch: something went wrong' : null),
            'error_kind' => $kind,
            'started_at' => $startedAt,
        ]);
        if ($status === 'success' && ($source->last_fetched_at === null || $source->last_fetched_at->lt($startedAt))) {
            $source->forceFill(['last_fetched_at' => $startedAt])->save();
        }
    }

    public function test_the_page_is_public_and_linked_from_the_footer(): void
    {
        $this->get(route('jobs.index'))->assertSee(route('status'));
        $this->get(route('status'))->assertOk()->assertSee('Status sumber data');
    }

    public function test_a_source_fetched_recently_is_healthy_with_its_numbers(): void
    {
        $source = Source::factory()->create(['name' => 'Acme Careers']);
        $this->log($source, 7, durationMs: 400);
        $this->log($source, 1, durationMs: 1600);
        JobListing::factory()->count(2)->fromSource($source)->create();
        JobListing::factory()->closed()->fromSource($source)->create();

        $this->get(route('status'))
            ->assertSeeInOrder(['Acme Careers', 'Sehat'])
            ->assertSee('2/2')               // successes / attempts in the window
            ->assertSeeInOrder(['1,6 dtk', '1,0 dtk']) // last, then average duration
            ->assertSee('1 dari 1 sumber sehat');

        $this->assertSame(2, (new SourceHealth)->all()->sole()->openListings);
    }

    public function test_a_failed_last_attempt_shows_only_the_error_category(): void
    {
        $source = Source::factory()->create(['name' => 'Flaky Board']);
        $this->log($source, 5);
        $this->log($source, 1, 'failed', 'save_failed',
            error: 'save: upsert listing "X": ERROR: duplicate key value violates unique constraint "job_listings_dedup_hash_unique" (SQLSTATE 23505)');

        $this->get(route('status'))
            ->assertSee('Gagal terakhir')
            ->assertSee('Gagal menyimpan ke database')
            ->assertSee('1/2')
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('job_listings_dedup_hash_unique');
    }

    public function test_a_source_without_a_success_for_a_day_is_stale(): void
    {
        $source = Source::factory()->create(['name' => 'Quiet Board']);
        $this->log($source, 30);
        $this->log($source, 2, 'failed', 'rate_limited');

        // "Tertinggal" also appears in the explanation above the list, so
        // look for the badge after the source's name.
        $this->get(route('status'))
            ->assertSeeInOrder(['Quiet Board', 'Tertinggal', 'Dibatasi sumber'])
            ->assertDontSee('Gagal terakhir')
            ->assertSee('0 dari 1 sumber sehat');
    }

    public function test_new_inactive_and_unknown_cases(): void
    {
        Source::factory()->create(['name' => 'Brand New']);
        Source::factory()->create(['name' => 'Switched Off', 'is_active' => false]);
        $future = Source::factory()->create(['name' => 'Future Kind']);
        $this->log($future, 3);
        $this->log($future, 1, 'failed', 'quota_exhausted'); // a kind the page has no label for yet

        $this->get(route('status'))
            ->assertSee('Belum pernah diambil')
            ->assertSee('Nonaktif')
            ->assertSee('Kesalahan lain')
            ->assertSeeInOrder(['Brand New', 'Future Kind', 'Switched Off']) // inactive last
            ->assertSee('0 dari 2 sumber sehat');
    }

    public function test_attempts_older_than_the_window_do_not_count(): void
    {
        $source = Source::factory()->create();
        $this->log($source, 24 * 8, 'failed', 'timeout'); // eight days ago
        $this->log($source, 1);

        $this->get(route('status'))->assertSee('1/1');
    }

    public function test_query_count_does_not_grow_with_the_number_of_sources(): void
    {
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('status'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        Source::factory()->count(2)->create()->each(fn (Source $s) => $this->log($s, 1));
        $few = $countQueries();

        Source::factory()->count(8)->create()->each(fn (Source $s) => $this->log($s, 1));
        $many = $countQueries();

        $this->assertSame($few, $many, 'Each source must not run its own queries (N+1).');
    }
}
