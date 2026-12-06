<?php

namespace Tests\Feature;

use App\Http\Controllers\JobListingController;
use App\Models\JobListing;
use App\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobListingIndexTest extends TestCase
{
    use RefreshDatabase;

    private Source $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = Source::factory()->create(['name' => 'Remotive']);
    }

    private function listing(array $attributes = []): JobListing
    {
        return JobListing::factory()->fromSource($this->source)->create($attributes);
    }

    public function test_it_lists_open_listings_newest_first(): void
    {
        $this->listing(['title' => 'Older Job', 'posted_at' => now()->subDays(5)]);
        $this->listing(['title' => 'Newer Job', 'posted_at' => now()->subDay()]);
        // No posting date: falls back to first_seen_at.
        $this->listing(['title' => 'Undated Job', 'posted_at' => null, 'first_seen_at' => now()->subDays(3)]);
        $this->listing(['title' => 'Closed Job'])->forceFill(['closed_at' => now()])->save();

        $this->get(route('jobs.index'))
            ->assertOk()
            ->assertSeeInOrder(['Newer Job', 'Undated Job', 'Older Job'])
            ->assertDontSee('Closed Job')
            ->assertSee('3 lowongan');
    }

    public function test_search_matches_title_or_company_case_insensitively(): void
    {
        $this->listing(['title' => 'Laravel Developer', 'company' => 'Acme']);
        $this->listing(['title' => 'Backend Engineer', 'company' => 'LaraTech']);
        $this->listing(['title' => 'Go Developer', 'company' => 'Gopher Inc']);

        $this->get(route('jobs.index', ['q' => 'lara']))
            ->assertSee('Laravel Developer')
            ->assertSee('Backend Engineer')
            ->assertDontSee('Go Developer');
    }

    public function test_search_does_not_bring_back_closed_or_filtered_out_listings(): void
    {
        // If the OR were ever left ungrouped, the SQL would become
        // "(closed_at IS NULL AND title ILIKE x) OR (company ILIKE x AND level = 'junior')"
        // and this closed junior listing would match the second half.
        JobListing::factory()->fromSource($this->source)->closed()
            ->create(['title' => 'Closed Role', 'company' => 'Laravel Shop', 'level' => 'junior']);
        $this->listing(['title' => 'Senior Role', 'company' => 'Laravel Shop', 'level' => 'senior']);

        $this->get(route('jobs.index', ['q' => 'laravel', 'level' => 'junior']))
            ->assertDontSee('Closed Role')
            ->assertDontSee('Senior Role')
            ->assertSee('0 lowongan');
    }

    public function test_like_wildcards_typed_by_the_user_are_matched_literally(): void
    {
        $this->listing(['title' => '100% Remote Developer']);
        $this->listing(['title' => 'Backend Developer']);

        $this->get(route('jobs.index', ['q' => '%']))
            ->assertSee('100% Remote Developer')
            ->assertDontSee('Backend Developer');
    }

    public function test_it_filters_by_location_remote_type_and_level(): void
    {
        $this->listing(['title' => 'Match', 'city' => 'Palembang', 'location' => 'Palembang, Indonesia', 'remote_type' => 'onsite', 'level' => 'junior']);
        $this->listing(['title' => 'Wrong City', 'city' => 'Jakarta', 'location' => 'Jakarta', 'remote_type' => 'onsite', 'level' => 'junior']);
        $this->listing(['title' => 'Wrong Type', 'city' => 'Palembang', 'location' => 'Palembang', 'remote_type' => 'remote', 'level' => 'junior']);
        $this->listing(['title' => 'Wrong Level', 'city' => 'Palembang', 'location' => 'Palembang', 'remote_type' => 'onsite', 'level' => 'senior']);

        $this->get(route('jobs.index', ['location' => 'palembang', 'remote' => 'onsite', 'level' => 'junior']))
            ->assertSee('Match')
            ->assertDontSee('Wrong City')
            ->assertDontSee('Wrong Type')
            ->assertDontSee('Wrong Level');
    }

    public function test_invalid_filters_redirect_to_the_plain_list(): void
    {
        $this->get(route('jobs.index', ['level' => 'hacker']))
            ->assertRedirect(route('jobs.index'))
            ->assertSessionHasErrors('level');
    }

    public function test_each_listing_links_back_to_its_source(): void
    {
        $job = $this->listing(['title' => 'Attributed Job']);
        $url = $job->sources->first()->pivot->url;

        $this->get(route('jobs.index'))
            ->assertSee('via', false)
            ->assertSee('href="'.e($url).'"', false)
            ->assertSee('Remotive');
    }

    public function test_a_listing_posted_several_times_by_one_source_gets_one_link(): void
    {
        // A board posting the same role once per office: one listing, two rows.
        JobListing::factory()->fromSource($this->source)->fromSource($this->source)->create();

        $html = $this->get(route('jobs.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '>Remotive</a>'));
    }

    public function test_query_count_does_not_grow_with_the_number_of_listings(): void
    {
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('jobs.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        JobListing::factory()->count(2)->fromSource($this->source)->create();
        $few = $countQueries();

        JobListing::factory()->count(10)->fromSource($this->source)->create();
        $many = $countQueries();

        $this->assertSame($few, $many, 'Each listing must not trigger its own query (N+1).');
    }

    public function test_pagination_keeps_the_filters(): void
    {
        JobListing::factory()
            ->count(JobListingController::PER_PAGE + 1)
            ->fromSource($this->source)
            ->create(['level' => 'junior']);

        $this->get(route('jobs.index', ['level' => 'junior']))
            ->assertSee('Halaman 1 dari 2')
            ->assertSee('level=junior&amp;page=2', false);
    }
}
