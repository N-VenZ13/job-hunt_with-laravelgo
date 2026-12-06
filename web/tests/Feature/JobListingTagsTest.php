<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobListingTagsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_job_page_lists_the_detected_technologies(): void
    {
        $job = JobListing::factory()->create();
        $job->tags()->attach([
            Tag::factory()->create(['name' => 'PostgreSQL'])->id,
            Tag::factory()->create(['name' => 'Laravel'])->id,
        ]);

        $this->get(route('jobs.show', $job))
            ->assertOk()
            ->assertSeeInOrder(['Laravel', 'PostgreSQL']); // by name
    }

    public function test_the_job_list_shows_tags_of_each_listing(): void
    {
        $laravel = Tag::factory()->create(['name' => 'Laravel']);
        $go = Tag::factory()->create(['name' => 'Golang Tag']);
        JobListing::factory()->create(['title' => 'PHP Developer'])->tags()->attach($laravel);
        JobListing::factory()->create(['title' => 'Backend Engineer'])->tags()->attach($go);
        JobListing::factory()->create(['title' => 'Untagged Role']);

        $this->get(route('jobs.index'))
            ->assertOk()
            ->assertSee('Laravel')
            ->assertSee('Golang Tag');
    }

    public function test_tags_are_loaded_in_one_query_for_the_whole_page(): void
    {
        $tag = Tag::factory()->create();
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('jobs.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        JobListing::factory()->count(2)->hasAttached($tag)->create();
        $few = $countQueries();

        JobListing::factory()->count(10)->hasAttached($tag)->create();
        $many = $countQueries();

        $this->assertSame($few, $many, 'Each listing must not load its tags with its own query (N+1).');
    }
}
