<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\Tag;
use App\Queries\JobStats;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_is_public_and_linked_from_the_header(): void
    {
        $this->get(route('jobs.index'))->assertSee(route('stats'));
        $this->get(route('stats'))->assertOk()->assertSee('Statistik lowongan');
    }

    public function test_the_summary_counts_open_listings_and_companies_case_insensitively(): void
    {
        JobListing::factory()->create(['company' => 'Acme']);
        JobListing::factory()->create(['company' => 'ACME']);
        JobListing::factory()->create(['company' => 'Globex']);
        JobListing::factory()->closed()->create(['company' => 'Initech']);

        $this->get(route('stats'))
            ->assertSeeHtmlInOrder(['>3</span> lowongan terbuka', '>2</span> perusahaan']);
    }

    public function test_skills_are_ranked_by_companies_not_by_listings(): void
    {
        $java = Tag::factory()->create(['name' => 'Java', 'category' => 'language']);
        $go = Tag::factory()->create(['name' => 'Go', 'category' => 'language']);

        // One company with three Java roles...
        JobListing::factory()->count(3)->hasAttached($java)->create(['company' => 'Bigco']);
        // ...against two companies asking for Go.
        JobListing::factory()->hasAttached($go)->create(['company' => 'Alpha']);
        JobListing::factory()->hasAttached($go)->create(['company' => 'Beta']);
        JobListing::factory()->hasAttached($go)->create(['company' => 'BETA']); // same company
        // Closed listings do not count.
        JobListing::factory()->count(5)->closed()->hasAttached($java)->create(['company' => 'Gamma']);

        $tags = (new JobStats)->topTags();

        $this->assertSame(['Go', 'Java'], $tags->pluck('name')->all());
        $this->assertSame([3, 3], $tags->pluck('listings')->all());
        $this->assertSame([2, 1], $tags->pluck('companies')->all());

        $this->get(route('stats'))
            ->assertSeeTextInOrder(['Go', '3 lowongan · 2 perusahaan', 'Java', '3 lowongan · 1 perusahaan']);
    }

    public function test_the_heading_names_the_most_wanted_skill(): void
    {
        $go = Tag::factory()->create(['name' => 'Go', 'category' => 'language']);
        $redis = Tag::factory()->create(['name' => 'Redis', 'category' => 'database']);
        JobListing::factory()->hasAttached($go)->create(['company' => 'Alpha']);
        JobListing::factory()->hasAttached($go)->hasAttached($redis)->create(['company' => 'Beta']);
        JobListing::factory()->create(['company' => 'Gamma']);

        $this->get(route('stats'))
            ->assertSee('Go paling banyak dicari')
            ->assertSee('Diminta 2 dari 3 perusahaan');
        $this->get(route('stats', ['category' => 'database']))
            ->assertSee('Database: Redis paling banyak dicari')
            ->assertSee('Diminta 1 dari 3 perusahaan');
    }

    public function test_a_shared_first_place_names_no_winner(): void
    {
        JobListing::factory()->create(['company' => 'Alpha'])->tags()->attach([
            Tag::factory()->create(['name' => 'Go'])->id,
            Tag::factory()->create(['name' => 'Java'])->id,
        ]);

        $this->get(route('stats'))->assertSee('Statistik lowongan')->assertDontSee('paling banyak dicari');
    }

    public function test_skills_can_be_narrowed_to_one_category(): void
    {
        JobListing::factory()->hasAttached(Tag::factory()->state(['name' => 'PostgreSQL', 'category' => 'database']))->create();
        JobListing::factory()->hasAttached(Tag::factory()->state(['name' => 'Laravel', 'category' => 'framework']))->create();

        $this->get(route('stats', ['category' => 'database']))
            ->assertSee('PostgreSQL')
            ->assertDontSee('Laravel');

        // An unknown category shows everything instead of an error.
        $this->get(route('stats', ['category' => 'astrology']))
            ->assertOk()
            ->assertSee('PostgreSQL')
            ->assertSee('Laravel');
    }

    public function test_cities_group_listings_without_a_city_together(): void
    {
        JobListing::factory()->count(2)->create(['city' => 'Jakarta']);
        JobListing::factory()->create(['city' => 'Palembang']);
        JobListing::factory()->count(3)->create(['city' => null]);
        JobListing::factory()->closed()->create(['city' => 'Bandung']);

        $this->get(route('stats'))
            ->assertSeeInOrder(['Remote / tanpa kota', 'Jakarta', 'Palembang'])
            ->assertDontSee('Bandung');
    }

    public function test_weeks_follow_jakarta_time_and_empty_weeks_are_kept(): void
    {
        // Wednesday 2 December 2026, 10:00 WIB.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00', 'Asia/Jakarta'));

        // Eloquent saves a date's wall-clock time without converting it, so
        // times must be given in UTC, like the app (and the fetcher) store them.
        $wib = fn (string $time) => CarbonImmutable::parse($time, 'Asia/Jakarta')->utc();

        // Monday 30 November 05:00 WIB is still Sunday in UTC; it belongs to this week.
        JobListing::factory()->create(['first_seen_at' => $wib('2026-11-30 05:00')]);
        // Sunday 29 November 23:00 WIB belongs to the week before.
        JobListing::factory()->closed()->create(['first_seen_at' => $wib('2026-11-29 23:00')]);
        // Older than twelve weeks: left out.
        JobListing::factory()->create(['first_seen_at' => $wib('2026-08-01 12:00')]);

        $weeks = (new JobStats)->weeklyNew();

        $this->assertCount(JobStats::TREND_WEEKS, $weeks);
        $this->assertSame('2026-09-14', $weeks->first()['week']->format('Y-m-d'));
        $this->assertSame('2026-11-30', $weeks->last()['week']->format('Y-m-d'));
        $this->assertSame(1, $weeks->last()['listings']);
        $this->assertSame(1, $weeks[JobStats::TREND_WEEKS - 2]['listings']); // closed ones still count
        $this->assertSame(2, $weeks->sum('listings'));
    }

    public function test_an_empty_database_shows_friendly_messages(): void
    {
        $this->get(route('stats'))
            ->assertOk()
            ->assertSee('Belum ada data')
            ->assertSee('Belum ada lowongan terbuka');
    }
}
