<?php

namespace Tests\Feature;

use App\Http\Controllers\JobListingController;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\Source;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JobListingSearchTest extends TestCase
{
    use RefreshDatabase;

    private function listing(string $title, string $company = 'Acme', ?string $description = null, array $attributes = []): JobListing
    {
        return JobListing::factory()->create([
            'title' => $title, 'company' => $company, 'description' => $description, ...$attributes,
        ]);
    }

    /**
     * Titles in the order the page shows them.
     *
     * @return list<string>
     */
    private function search(string $term, array $query = []): array
    {
        return $this->get(route('jobs.index', ['q' => $term, ...$query]))->assertOk()->viewData('jobs')->pluck('title')->all();
    }

    public function test_the_order_of_the_words_does_not_matter(): void
    {
        $this->listing('Junior Laravel Developer');

        $this->assertCount(1, $this->search('laravel junior'));
        $this->assertCount(1, $this->search('DEVELOPER laravel'));
    }

    public function test_every_word_must_be_found_in_the_title_or_company(): void
    {
        $this->listing('Backend Engineer', 'Stockbit');
        $this->listing('Backend Engineer II', 'GoTo');
        $this->listing('Data Analyst', 'Stockbit');

        $this->assertSame(['Backend Engineer'], $this->search('stockbit backend'));
    }

    public function test_the_start_of_a_word_is_enough_unless_it_is_very_short(): void
    {
        $this->listing('Go Developer', 'Acme', attributes: ['posted_at' => now()]);
        $this->listing('Laravel Developer', 'Google', attributes: ['posted_at' => now()->subDay()]);
        $this->listing('Cloud Engineer', 'Acme', attributes: ['posted_at' => now()->subDays(2)]);

        $this->assertSame(['Laravel Developer'], $this->search('lara'));
        $this->assertSame(['Go Developer'], $this->search('go'));
        // PostgreSQL reduces "C++" to "c", which must not match "Cloud".
        $this->assertSame([], $this->search('C++'));
    }

    public function test_related_words_are_not_treated_as_the_same_word(): void
    {
        // An English dictionary would reduce both to "develop".
        $this->listing('Software Developer');
        $this->listing('Business Development Manager');

        $this->assertSame(['Software Developer'], $this->search('developer'));
    }

    public function test_technologies_written_with_a_slash_or_a_dot_are_found(): void
    {
        $this->listing('PHP/Laravel Developer');
        $this->listing('Node.js Developer');

        $this->assertSame(['PHP/Laravel Developer'], $this->search('laravel'));
        $this->assertSame(['PHP/Laravel Developer'], $this->search('laravel/php'));
        $this->assertSame(['Node.js Developer'], $this->search('node.js'));
        $this->assertSame(['Node.js Developer'], $this->search('node'));
    }

    public function test_the_description_is_searched_only_when_asked(): void
    {
        $this->listing('Platform Engineer', description: 'You run Kubernetes clusters for a fintech.');

        $this->assertSame([], $this->search('kubernetes'));
        $this->assertSame([], $this->search('kubernetes', ['in_description' => '0']));
        $this->assertSame(['Platform Engineer'], $this->search('kubernetes', ['in_description' => '1']));
        $this->assertSame(['Platform Engineer'], $this->search('fintech platform', ['in_description' => '1']));
    }

    public function test_title_matches_come_before_description_matches(): void
    {
        $this->listing('Data Analyst', description: 'Work with the backend team.', attributes: ['posted_at' => now()]);
        $this->listing('Old Backend Engineer', attributes: ['posted_at' => now()->subDays(9)]);
        $this->listing('New Backend Engineer', attributes: ['posted_at' => now()->subDays(8)]);

        $this->assertSame(
            ['New Backend Engineer', 'Old Backend Engineer', 'Data Analyst'],
            $this->search('backend', ['in_description' => '1']),
        );
    }

    public function test_search_follows_changes_made_outside_the_website(): void
    {
        $job = $this->listing('Backend Engineer');

        // The fetcher writes with plain SQL; no Eloquent event is involved.
        JobListing::query()->whereKey($job->id)->toBase()->update(['title' => 'Kotlin Engineer']);

        $this->assertSame([], $this->search('backend'));
        $this->assertSame(['Kotlin Engineer'], $this->search('kotlin'));
    }

    public static function trickyInput(): array
    {
        return [
            'or' => ['laravel | golang'],
            'not' => ['!golang'],
            'closing the quote' => ["laravel' | 'golang"],
            'a weight' => ['golang:C'],
            'a backslash' => ['golang\\'],
            'only a quote' => ["'"],
            'only symbols' => ['% & _'],
        ];
    }

    #[DataProvider('trickyInput')]
    public function test_search_operators_are_plain_text(string $term): void
    {
        $this->listing('Laravel Developer', description: 'Not golang.');

        $this->assertSame([], $this->search($term));
    }

    public function test_symbols_between_words_are_ignored(): void
    {
        $this->listing('Backend Engineer (Remote)');

        $this->assertCount(1, $this->search('backend & (remote) -'));
    }

    public function test_the_description_choice_stays_in_the_form_and_in_links(): void
    {
        $tag = Tag::factory()->create(['slug' => 'docker']);
        JobListing::factory()->count(JobListingController::PER_PAGE + 1)->hasAttached($tag)
            ->create(['title' => 'Engineer', 'description' => 'Kubernetes']);

        $query = ['q' => 'kubernetes', 'in_description' => '1'];
        $response = $this->get(route('jobs.index', $query));

        $this->assertMatchesRegularExpression('/name="in_description" value="1"[^>]*\schecked/', $response->getContent());
        $response->assertSee('href="'.e(route('jobs.index', [...$query, 'tag' => 'docker'])).'"', false)
            ->assertSee(e(route('jobs.index', [...$query, 'page' => 2])), false);

        $this->assertDoesNotMatchRegularExpression(
            '/name="in_description" value="1"[^>]*\schecked/',
            $this->get(route('jobs.index', ['q' => 'engineer']))->getContent(),
        );
    }

    public function test_an_empty_result_offers_to_search_the_description(): void
    {
        $link = 'href="'.e(route('jobs.index', ['q' => 'kubernetes', 'level' => 'junior', 'in_description' => 1])).'"';

        $this->get(route('jobs.index', ['q' => 'kubernetes', 'level' => 'junior']))->assertSee($link, false);

        // Nothing left to offer, or no keyword to search for.
        $this->get(route('jobs.index', ['q' => 'kubernetes', 'in_description' => '1']))->assertDontSee('juga di deskripsi</a>', false);
        $this->get(route('jobs.index', ['level' => 'junior']))->assertDontSee('juga di deskripsi</a>', false);
    }

    public function test_a_description_search_is_not_offered_as_an_alert(): void
    {
        $this->get(route('jobs.index', ['q' => 'kubernetes', 'in_description' => '1']))
            ->assertDontSee('Simpan pencarian ini sebagai alert')
            ->assertSee('Pencarian di deskripsi tidak bisa disimpan sebagai alert');

        // Ticked without a keyword it changes nothing, so it blocks nothing.
        $this->get(route('jobs.index', ['level' => 'junior', 'in_description' => '1']))
            ->assertSee('Simpan pencarian ini sebagai alert');
        $this->get(route('jobs.index', ['in_description' => '1']))
            ->assertDontSee('sebagai alert');
    }

    public function test_alerts_ignore_the_description(): void
    {
        $source = Source::factory()->create(['allow_email' => true]);
        // The factory picks a random date, and alerts skip listings older than a week.
        $recent = JobListing::factory()->fromSource($source)->state(['first_seen_at' => now()->subHour()]);
        $recent->create(['title' => 'Data Analyst', 'description' => 'Junior role in the backend team.']);
        $match = $recent->create(['title' => 'Engineer, Backend (Junior)', 'description' => null]);
        $alert = JobAlert::factory()->create(['keyword' => 'junior backend', 'location' => null, 'level' => null]);

        $this->assertSame([$match->id], $alert->newMatches()->pluck('id')->all());
    }
}
