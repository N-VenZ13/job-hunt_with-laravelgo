<?php

namespace Tests\Feature;

use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\Source;
use App\Models\Tag;
use App\Queries\JobSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExperienceSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listing(string $title, ?int $years, array $attributes = []): JobListing
    {
        return JobListing::factory()->create(['title' => $title, 'min_experience_years' => $years, ...$attributes]);
    }

    private function oneForEachKindOfRequirement(): void
    {
        $this->listing('Zero', 0);
        $this->listing('One', 1);
        $this->listing('Two', 2);
        $this->listing('Three', 3);
        $this->listing('Twelve', 12);
        $this->listing('Silent', null);
        $this->listing('Closed Zero', 0, ['closed_at' => now()]);
    }

    public static function choices(): array
    {
        return [
            'no experience' => ['0', ['Zero']],
            'two years also covers less' => ['2', ['One', 'Two', 'Zero']],
            'the last column has no upper limit' => ['8', ['One', 'Three', 'Twelve', 'Two', 'Zero']],
            'not mentioned' => ['unknown', ['Silent']],
        ];
    }

    #[DataProvider('choices')]
    public function test_it_lists_what_someone_with_that_experience_can_apply_to(string $years, array $expected): void
    {
        $this->oneForEachKindOfRequirement();

        $jobs = $this->get(route('jobs.index', ['experience' => $years]))->assertOk()->viewData('jobs');

        $this->assertSame($expected, $jobs->pluck('title')->sort()->values()->all());
    }

    public static function invalidChoices(): array
    {
        return ['too high' => ['9'], 'negative' => ['-1'], 'a word' => ['nol'], 'a list' => [['0']]];
    }

    #[DataProvider('invalidChoices')]
    public function test_an_invalid_choice_goes_back_to_the_plain_list(string|array $years): void
    {
        $this->get(route('jobs.index', ['experience' => $years]))->assertRedirect(route('jobs.index'));
    }

    public function test_the_chart_counts_every_year_and_follows_the_other_filters(): void
    {
        $this->oneForEachKindOfRequirement();
        $this->listing('Zero in Palembang', 0, ['location' => 'Palembang']);

        $counts = fn (array $query): array => $this->get(route('jobs.index', $query))->viewData('counts');

        $all = [0 => 2, 1 => 1, 2 => 1, 3 => 1, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 1, 'unknown' => 1];
        $this->assertSame($all, $counts([]));
        // A choice must not empty the other columns, or there is no way to compare.
        $this->assertSame($all, $counts(['experience' => 0]));
        $this->assertSame(1, array_sum($counts(['location' => 'Palembang'])));
    }

    public function test_a_column_keeps_the_other_filters_and_marks_the_choice(): void
    {
        $this->listing('Two', 2, ['level' => 'junior']);

        $response = $this->get(route('jobs.index', ['level' => 'junior', 'experience' => 2, 'page' => 1]));

        // Zero is a real value: a careless array_filter() would drop it from the link.
        $response->assertSee('href="'.e(route('jobs.index', ['experience' => 0, 'level' => 'junior'])).'"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'aria-current="true"'));
        $this->assertMatchesRegularExpression('/aria-current="true"\s+aria-label="2 tahun, 1 lowongan"/', $response->getContent());
        // Searching again from here must not lose the choice.
        $response->assertSee('<input type="hidden" name="experience" value="2">', false);
    }

    public function test_many_listings_share_a_square(): void
    {
        $squares = fn (): int => substr_count($this->get(route('jobs.index'))->getContent(), 'aspect-square');

        JobListing::factory()->count(36)->create(['min_experience_years' => 0]);
        $this->assertSame(36, $squares());
        $this->get(route('jobs.index'))->assertSee('Satu kotak, satu lowongan.');

        JobListing::factory()->create(['min_experience_years' => 0]);
        $this->assertSame(19, $squares()); // 37 listings, two to a square
        $this->get(route('jobs.index'))->assertSee('Satu kotak, 2 lowongan.');
    }

    public function test_the_home_page_starts_with_what_needs_no_experience(): void
    {
        JobListing::factory()->count(6)->create(['min_experience_years' => 0]);
        $this->listing('One', 1);
        $this->listing('Silent', null);

        $response = $this->get(route('jobs.index'))
            ->assertSee("Pengalaman 0 tahun?\nAda 6 lowongan untukmu")
            ->assertSeeInOrder(['Bisa kamu lamar sekarang', 'Lihat 1 lainnya', 'Selangkah lagi', 'Semua lowongan terbaru', '8 lowongan'])
            ->assertSee('Lihat juga 1 lowongan yang tidak menyebut pengalaman');

        $this->assertCount(5, $response->viewData('reachable'));
        $this->assertSame(['One'], $response->viewData('nextStep')->pluck('title')->all());
    }

    public function test_the_chart_is_left_out_when_nothing_matches(): void
    {
        $this->listing('Two', 2);

        $this->get(route('jobs.index', ['q' => 'kotlin']))->assertDontSee('Pilih tahun pengalamanmu');
        $this->get(route('jobs.index', ['q' => 'two']))->assertSee('Pilih tahun pengalamanmu');
    }

    public function test_the_home_page_without_such_listings_shows_the_plain_list(): void
    {
        $this->listing('Senior Only', 6);

        $this->get(route('jobs.index'))
            ->assertSee('Belum ada lowongan untuk pengalaman 0 tahun')
            ->assertDontSee('Bisa kamu lamar sekarang')
            ->assertDontSee('Selangkah lagi')
            ->assertSee('Senior Only');
    }

    public function test_the_next_step_asks_for_one_more_year_and_respects_the_filters(): void
    {
        $this->oneForEachKindOfRequirement();
        $this->listing('Three in Palembang', 3, ['location' => 'Palembang']);

        $next = fn (array $query) => $this->get(route('jobs.index', $query))->viewData('nextStep')?->pluck('title')->sort()->values()->all();

        $this->assertSame(['Three', 'Three in Palembang'], $next(['experience' => 2]));
        $this->assertSame(['Three in Palembang'], $next(['experience' => 2, 'location' => 'Palembang']));
        $this->assertNull($next(['experience' => 3]), 'nothing asks for four years');
        $this->assertNull($next(['experience' => 7]), '8+ is not one step away');
        $this->assertNull($next(['level' => 'junior']), 'no experience chosen');
    }

    public function test_groups_are_not_repeated_on_later_pages(): void
    {
        JobListing::factory()->count(21)->create(['min_experience_years' => 0]);
        $this->listing('One', 1);

        $this->get(route('jobs.index', ['page' => 2]))->assertDontSee('Selangkah lagi')->assertDontSee('Bisa kamu lamar sekarang');
        $this->get(route('jobs.index', ['experience' => 0, 'page' => 2]))->assertDontSee('Selangkah lagi')->assertSee('Halaman 2 dari 2');
    }

    public static function headings(): array
    {
        return [
            [['experience' => '0'], 3, "Pengalaman 0 tahun?\nAda 3 lowongan untukmu"],
            [['experience' => '8'], 3, "Pengalaman 8 tahun lebih?\nAda 3 lowongan untukmu"],
            [['experience' => '0', 'location' => 'Jakarta'], 3, "Pengalaman 0 tahun?\nAda 3 lowongan di Jakarta"],
            [['experience' => '0', 'level' => 'intern'], 0, 'Belum ada lowongan magang untuk pengalaman 0 tahun'],
            [['experience' => 'unknown'], 1200, '1.200 lowongan tidak menyebut pengalaman'],
            [['level' => 'junior', 'remote' => 'remote', 'location' => 'Jakarta', 'q' => 'backend'], 18, '18 lowongan junior remote "backend" di Jakarta'],
            [['q' => '', 'in_description' => '0'], 11, "Pengalaman 0 tahun?\nAda 11 lowongan untukmu"],
        ];
    }

    #[DataProvider('headings')]
    public function test_the_heading_says_what_was_searched(array $filters, int $total, string $expected): void
    {
        $this->assertSame($expected, (new JobSearch($filters))->heading($total));
    }

    public function test_each_active_filter_can_be_removed_on_its_own(): void
    {
        Tag::factory()->create(['slug' => 'go', 'name' => 'Go']);
        $query = ['experience' => '0', 'q' => 'backend', 'level' => 'junior', 'tag' => 'go'];

        $response = $this->get(route('jobs.index', $query));

        foreach (['experience' => 'Pengalaman 0 tahun', 'q' => '&quot;backend&quot;', 'level' => 'Junior', 'tag' => 'Go'] as $name => $label) {
            $rest = array_diff_key($query, [$name => null]);
            $this->assertMatchesRegularExpression(
                '/<a href="'.preg_quote(e(route('jobs.index', $rest)), '/').'" aria-label="Hapus filter '.preg_quote($label, '/').'"/',
                $response->getContent(),
            );
        }
        $this->get(route('jobs.index'))->assertDontSee('Hapus filter');
        $this->get(route('jobs.index', ['experience' => 8]))->assertSee('Hapus filter Pengalaman 8+ tahun');
    }

    #[DataProvider('choices')]
    public function test_an_alert_for_the_same_choice_matches_the_same_listings(string $years, array $expected): void
    {
        $this->oneForEachKindOfRequirement();
        // Alerts leave out old listings and sources that forbid email.
        $source = Source::factory()->create(['allow_email' => true]);
        JobListing::query()->update(['first_seen_at' => now()->subHour()]);
        JobListing::query()->each(fn (JobListing $listing) => $listing->sources()->attach($source, [
            'external_id' => (string) $listing->id, 'url' => 'https://example.com', 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]));

        $alert = JobAlert::factory()->create(['keyword' => null, 'location' => null, 'level' => null, 'experience' => $years]);

        $this->assertSame($expected, $alert->newMatches()->pluck('title')->sort()->values()->all());
    }

    public function test_the_chart_and_groups_do_not_query_per_listing(): void
    {
        $queries = function (): int {
            $count = 0;
            DB::listen(function () use (&$count): void {
                $count++;
            });
            $this->get(route('jobs.index'))->assertOk();

            return $count;
        };

        $this->listing('Zero', 0);
        $this->listing('One', 1);
        $few = $queries();
        JobListing::factory()->count(4)->create(['min_experience_years' => 0]);
        JobListing::factory()->count(2)->create(['min_experience_years' => 1]);

        // The first listener still counts too, but only into its own variable.
        $this->assertSame($few, $queries());
    }
}
