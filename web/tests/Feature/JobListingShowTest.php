<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\Source;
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
}
