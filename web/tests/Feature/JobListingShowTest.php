<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\Source;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobListingShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_the_listing_with_an_apply_link_to_the_source(): void
    {
        $source = Source::factory()->create(['name' => 'Remotive']);
        $job = JobListing::factory()->fromSource($source)->create([
            'title' => 'Junior Laravel Developer',
            'description' => "Build APIs.\nWrite tests.",
            'salary_min' => 8_000_000,
            'salary_max' => 12_000_000,
            'salary_currency' => 'IDR',
            'salary_period' => 'month',
        ]);
        $url = $job->sources->first()->pivot->url;

        $this->get(route('jobs.show', $job))
            ->assertOk()
            ->assertSee('Junior Laravel Developer')
            ->assertSee('IDR 8.000.000–12.000.000 / bulan')
            ->assertSee("Build APIs.\nWrite tests.", false)
            ->assertSee('Lamar di Remotive')
            ->assertSee('href="'.e($url).'"', false);
    }

    public function test_a_company_careers_page_description_is_shortened_with_a_link(): void
    {
        $source = Source::factory()->create(['name' => 'Ajaib', 'type' => 'ats']);
        // Longer than the excerpt, so the last sentence falls outside it.
        $intro = str_repeat('Build reliable payment services. ', 25);
        $this->assertGreaterThan(JobListing::DESCRIPTION_EXCERPT_LENGTH, strlen($intro));
        $job = JobListing::factory()->fromSource($source)->create([
            'description' => $intro."\n\nThe secret last sentence that should stay on the company page.",
        ]);
        $url = $job->sources->first()->pivot->url;

        $this->get(route('jobs.show', $job))
            ->assertOk()
            ->assertSee('Build reliable payment services.')
            ->assertDontSee('The secret last sentence')
            ->assertSee('Baca deskripsi lengkap di halaman Ajaib')
            ->assertSee('href="'.e($url).'"', false);
    }

    public function test_the_excerpt_keeps_paragraphs_and_whole_words(): void
    {
        $job = new JobListing;
        $job->description = "About us.\n\n".str_repeat('payment ', 100);
        $this->assertStringEndsWith('payme', mb_substr($job->description, 0, JobListing::DESCRIPTION_EXCERPT_LENGTH));

        $this->assertStringStartsWith("About us.\n\npayment payment", $job->description_excerpt);
        $this->assertStringEndsWith(' payment…', $job->description_excerpt);
        $this->assertLessThanOrEqual(JobListing::DESCRIPTION_EXCERPT_LENGTH + 1, mb_strlen($job->description_excerpt));

        $job->description = "Short.\nStays whole.";
        $this->assertSame("Short.\nStays whole.", $job->description_excerpt);
    }

    public function test_a_source_that_allows_republishing_shows_the_full_description(): void
    {
        $source = Source::factory()->create(['name' => 'Remotive', 'type' => 'api', 'adapter' => 'remotive', 'board' => null]);
        $long = str_repeat('Build reliable payment services. ', 30).'Final line.';
        $job = JobListing::factory()->fromSource($source)->create(['description' => $long]);

        $this->get(route('jobs.show', $job))
            ->assertSee('Final line.')
            ->assertDontSee('Baca deskripsi lengkap');
    }

    public function test_a_vacancy_also_on_a_careers_page_stays_an_excerpt(): void
    {
        $ats = Source::factory()->create(['type' => 'ats']);
        $api = Source::factory()->create(['type' => 'api', 'adapter' => 'himalayas', 'board' => null]);
        $job = JobListing::factory()->fromSource($ats)->fromSource($api)->create([
            'description' => str_repeat('Build reliable payment services. ', 30).'Final line.',
        ]);

        $this->get(route('jobs.show', $job))
            ->assertDontSee('Final line.')
            ->assertSee('Baca deskripsi lengkap');
    }

    public function test_a_manual_listing_links_to_the_original_announcement(): void
    {
        $source = Source::factory()->create(['name' => 'Input manual', 'type' => 'manual', 'adapter' => 'manual', 'board' => null]);
        $job = JobListing::factory()->fromSource($source)->create();

        $this->get(route('jobs.show', $job))
            ->assertSee('Buka pengumuman asli')
            ->assertDontSee('Lamar di Input manual')
            ->assertSee('href="'.e($job->sources->first()->pivot->url).'"', false);
    }

    public function test_description_is_escaped(): void
    {
        $job = JobListing::factory()->create(['description' => '<script>alert(1)</script>']);

        $this->get(route('jobs.show', $job))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_a_closed_listing_is_still_shown_with_a_notice(): void
    {
        $job = JobListing::factory()->closed()->create();

        $this->get(route('jobs.show', $job))
            ->assertOk()
            ->assertSee('sudah tidak tercantum di sumbernya');
    }

    public function test_an_unknown_listing_returns_404(): void
    {
        $this->get('/jobs/999999')->assertNotFound();
    }

    public function test_other_listings_ask_for_the_same_experience_and_share_technologies(): void
    {
        [$go, $laravel, $docker] = Tag::factory()->count(3)->create();
        $make = fn (string $title, ?int $years, array $tags, array $more = []) => JobListing::factory()->hasAttached($tags)
            ->create(['title' => $title, 'min_experience_years' => $years, 'posted_at' => now()->subDays(5), ...$more]);

        $job = $make('This One', 0, [$go, $laravel]);
        $make('No Overlap But New', 0, [$docker], ['posted_at' => now()]);
        $make('One In Common', 0, [$go, $docker]);
        $make('Two In Common', 0, [$laravel, $go]);
        $make('Nothing Shared And Old', 0, [], ['posted_at' => now()->subDays(9)]);
        $make('Wants A Year', 1, [$go, $laravel]);
        $make('Silent', null, [$go, $laravel]);
        $make('Closed', 0, [$go, $laravel], ['closed_at' => now()]);

        $response = $this->get(route('jobs.show', $job))->assertSee('Lowongan lain yang menerima 0 tahun');

        $this->assertSame(
            ['Two In Common', 'One In Common', 'No Overlap But New'],
            $response->viewData('similar')->pluck('title')->all(),
        );
    }

    public function test_there_are_no_other_listings_without_a_number_to_compare(): void
    {
        $job = JobListing::factory()->create(['min_experience_years' => null]);
        JobListing::factory()->count(2)->create(['min_experience_years' => null]);

        $this->get(route('jobs.show', $job))->assertOk()->assertDontSee('Lowongan lain yang');

        // The only one of its kind: no empty section either.
        $this->get(route('jobs.show', JobListing::factory()->create(['min_experience_years' => 4])))
            ->assertOk()->assertDontSee('Lowongan lain yang');
    }

    public function test_the_experience_is_shown_as_a_number_when_it_is_known(): void
    {
        $number = fn (?int $years): int => preg_match(
            '/<span aria-hidden="true"[^>]*text-sun[^>]*>'.$years.'<\/span>/',
            $this->get(route('jobs.show', JobListing::factory()->create(['min_experience_years' => $years])))->getContent(),
        );

        $this->assertSame(1, $number(0));
        $this->assertSame(1, $number(3));
        $this->assertSame(0, $number(null));
    }

    public function test_every_source_is_named_and_linked(): void
    {
        // Required by the terms of Remotive and Himalayas.
        $source = Source::factory()->create(['name' => 'Himalayas', 'type' => 'api']);
        $job = JobListing::factory()->fromSource($source)->create();

        $this->assertMatchesRegularExpression(
            '/Sumber:\s*<a href="'.preg_quote(e($job->sources->first()->pivot->url), '/').'"[^>]*>Himalayas<\/a>/',
            $this->get(route('jobs.show', $job))->getContent(),
        );
    }

    public function test_every_source_gets_one_apply_button(): void
    {
        $first = Source::factory()->create(['name' => 'Ajaib']);
        $second = Source::factory()->create(['name' => 'Himalayas', 'type' => 'api']);
        $job = JobListing::factory()->fromSource($first)->fromSource($second)->create(['description' => null]);

        // One element for phones and desktop, so a screen reader hears it once.
        $html = $this->get(route('jobs.show', $job))->getContent();
        $this->assertSame(1, substr_count($html, 'Lamar di Ajaib'));
        $this->assertSame(1, substr_count($html, 'Lamar di Himalayas'));
    }

    public function test_the_apply_link_opens_the_posting_the_fetcher_put_first(): void
    {
        $listing = JobListing::factory()->create();
        $source = Source::factory()->create(['name' => 'Acme', 'last_fetched_at' => now()]);
        $this->attachPosting($listing, $source, 'singapore', ['position' => 1, 'first_seen_at' => now()->subMonth()]);
        $this->attachPosting($listing, $source, 'jakarta', ['position' => 0]);

        foreach ([route('jobs.show', $listing), route('jobs.index', ['experience' => 'unknown'])] as $page) {
            $this->get($page)
                ->assertSee('https://example.com/jakarta')
                ->assertDontSee('https://example.com/singapore');
        }
    }

    public function test_a_posting_that_is_gone_is_not_linked(): void
    {
        $listing = JobListing::factory()->create();
        $source = Source::factory()->create(['last_fetched_at' => now()]);
        $this->attachPosting($listing, $source, 'gone', ['position' => 0, 'last_seen_at' => now()->subHours(6)]);
        $this->attachPosting($listing, $source, 'open', ['position' => 1]);
        $dropped = Source::factory()->create(['name' => 'Dropped It', 'last_fetched_at' => now()]);
        $this->attachPosting($listing, $dropped, 'dropped', ['last_seen_at' => now()->subHours(6)]);

        $this->get(route('jobs.show', $listing))
            ->assertSee('https://example.com/open')
            ->assertDontSee('https://example.com/gone')
            ->assertDontSee('Dropped It');
    }

    public function test_a_closed_listing_still_names_its_source(): void
    {
        $listing = JobListing::factory()->closed()->create();
        $source = Source::factory()->create(['name' => 'Acme Careers', 'last_fetched_at' => now()]);
        $this->attachPosting($listing, $source, 'gone', ['last_seen_at' => now()->subDay()]);

        $this->assertSame(['Acme Careers'], $listing->distinctSources()->pluck('name')->all());
    }

    private function attachPosting(JobListing $listing, Source $source, string $id, array $pivot = []): void
    {
        $listing->sources()->attach($source, [
            'external_id' => $id,
            'url' => "https://example.com/{$id}",
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            ...$pivot,
        ]);
    }
}
