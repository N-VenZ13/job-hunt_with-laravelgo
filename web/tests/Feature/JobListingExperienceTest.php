<?php

namespace Tests\Feature;

use App\Models\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobListingExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_required_experience_is_shown_on_the_list_and_the_job_page(): void
    {
        $job = JobListing::factory()->create(['title' => 'Backend Engineer', 'min_experience_years' => 2]);
        JobListing::factory()->create(['title' => 'Graduate Developer', 'level' => 'junior', 'min_experience_years' => 0]);
        JobListing::factory()->create(['title' => 'Mystery Role', 'min_experience_years' => null]);

        $this->get(route('jobs.index'))
            ->assertSee('Min. 2 thn pengalaman')
            ->assertSee('Terbuka untuk fresh graduate')
            ->assertDontSee('Min.  thn'); // nothing odd for listings that do not say

        $this->get(route('jobs.show', $job))->assertSee('Min. 2 thn pengalaman');
    }

    public function test_an_internship_does_not_promise_to_take_fresh_graduates(): void
    {
        $intern = JobListing::factory()->create(['level' => 'intern', 'min_experience_years' => 0]);
        $junior = JobListing::factory()->create(['level' => 'junior', 'min_experience_years' => 0]);

        $this->get(route('jobs.show', $intern))
            ->assertSee('Tanpa syarat pengalaman')
            ->assertDontSee('Terbuka untuk fresh graduate');
        $this->get(route('jobs.show', $junior))->assertSee('Terbuka untuk fresh graduate');
    }
}
