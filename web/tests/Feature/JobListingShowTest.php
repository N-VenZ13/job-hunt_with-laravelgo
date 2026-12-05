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
