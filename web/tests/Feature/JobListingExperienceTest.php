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
        JobListing::factory()->create(['title' => 'Graduate Developer', 'min_experience_years' => 0]);
        JobListing::factory()->create(['title' => 'Mystery Role', 'min_experience_years' => null]);

        $this->get(route('jobs.index'))
            ->assertSee('Min. 2 thn pengalaman')
            ->assertSee('Terbuka untuk fresh graduate')
            ->assertDontSee('Min.  thn'); // nothing odd for listings that do not say

        $this->get(route('jobs.show', $job))->assertSee('Min. 2 thn pengalaman');
    }
}
