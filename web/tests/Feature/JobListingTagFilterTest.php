<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\Tag;
use App\Queries\JobStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JobListingTagFilterTest extends TestCase
{
    use RefreshDatabase;

    private Tag $laravel;

    private Tag $go;

    protected function setUp(): void
    {
        parent::setUp();

        $this->laravel = Tag::factory()->create(['slug' => 'laravel', 'name' => 'Laravel']);
        $this->go = Tag::factory()->create(['slug' => 'go', 'name' => 'Go']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(string $title, array $tags, array $attributes = []): JobListing
    {
        return JobListing::factory()->hasAttached($tags)->create(['title' => $title, ...$attributes]);
    }

    /**
     * @return list<string>
     */
    private function titles(array $query): array
    {
        return $this->get(route('jobs.index', $query))->assertOk()->viewData('jobs')->pluck('title')->sort()->values()->all();
    }

    public function test_only_open_listings_with_the_tag_are_shown(): void
    {
        $this->listing('Both Role', [$this->laravel, $this->go]);
        $this->listing('Laravel Role', [$this->laravel]);
        $this->listing('Go Role', [$this->go]);
        $this->listing('Closed Role', [$this->laravel], ['closed_at' => now()]);

        $this->assertSame(['Both Role', 'Laravel Role'], $this->titles(['tag' => 'laravel']));
        $this->assertCount(3, $this->titles([]));
    }

    public function test_the_tag_combines_with_the_other_filters(): void
    {
        $this->listing('Junior Role', [$this->laravel], ['level' => 'junior']);
        $this->listing('Senior Role', [$this->laravel], ['level' => 'senior']);
        $this->listing('Junior Go Role', [$this->go], ['level' => 'junior']);

        $this->assertSame(['Junior Role'], $this->titles(['tag' => 'laravel', 'level' => 'junior']));
    }

    public static function invalidTags(): array
    {
        return ['unknown' => ['cobol'], 'name instead of slug' => ['Laravel'], 'a list' => [['laravel']]];
    }

    #[DataProvider('invalidTags')]
    public function test_an_invalid_tag_goes_back_to_the_plain_list(string|array $tag): void
    {
        $this->get(route('jobs.index', ['tag' => $tag]))->assertRedirect(route('jobs.index'));
    }

    public function test_tags_in_the_list_keep_the_current_filters_but_not_the_page(): void
    {
        JobListing::factory()->count(21)->hasAttached($this->go)->create(['level' => 'junior']);

        $this->get(route('jobs.index', ['level' => 'junior', 'page' => 2]))
            ->assertSee('href="'.e(route('jobs.index', ['level' => 'junior', 'tag' => 'go'])).'"', false);
    }

    public function test_tags_on_the_job_page_link_to_the_list(): void
    {
        $this->get(route('jobs.show', $this->listing('Go Role', [$this->go])))
            ->assertSee('href="'.e(route('jobs.index', ['tag' => 'go'])).'"', false);
    }

    public function test_the_form_offers_only_tags_with_open_listings(): void
    {
        $this->listing('Go Role', [$this->go]);
        $this->listing('Closed Role', [$this->laravel], ['closed_at' => now()]);

        $this->assertSame(['go'], $this->get(route('jobs.index'))->viewData('tags')->pluck('slug')->all());

        // A shared link still shows what it filters on.
        $this->get(route('jobs.index', ['tag' => 'laravel']))
            ->assertSeeHtml('<option value="laravel" selected')
            ->assertSee('Belum ada lowongan yang cocok');
    }

    public function test_saving_the_search_as_an_alert_keeps_the_tag(): void
    {
        $this->get(route('jobs.index', ['tag' => 'laravel', 'level' => 'junior']))
            ->assertSee('Simpan pencarian ini sebagai alert')
            ->assertSee('href="'.e(route('alerts.create', ['level' => 'junior', 'tag_id' => $this->laravel->id])).'"', false);
    }

    public function test_the_stats_link_leads_to_as_many_listings_as_it_says(): void
    {
        $this->listing('One', [$this->laravel]);
        $this->listing('Two', [$this->laravel, $this->go]);
        $this->listing('Closed', [$this->laravel], ['closed_at' => now()]);

        $this->get(route('stats'))->assertSee('href="'.e(route('jobs.index', ['tag' => 'laravel'])).'"', false);

        $shown = (new JobStats)->topTags()->firstWhere('slug', 'laravel')->listings;
        $this->assertSame($shown, count($this->titles(['tag' => 'laravel'])));
    }
}
