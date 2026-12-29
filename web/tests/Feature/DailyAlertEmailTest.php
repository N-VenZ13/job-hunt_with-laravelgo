<?php

namespace Tests\Feature;

use App\Jobs\SendDailyAlertDigest;
use App\Mail\DailyAlertDigest;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\Source;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class DailyAlertEmailTest extends TestCase
{
    use RefreshDatabase;

    private Source $allowed;

    private Source $remotive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->allowed = Source::factory()->create(['allow_email' => true]);
        $this->remotive = Source::factory()->create(['key' => 'remotive', 'type' => 'api', 'allow_email' => false]);
    }

    public function test_the_command_queues_one_job_per_verified_user_with_an_active_alert(): void
    {
        Queue::fake();

        $wanted = User::factory()->create();
        JobAlert::factory()->count(3)->for($wanted)->create(); // still one job

        JobAlert::factory()->for(User::factory()->unverified())->create();
        JobAlert::factory()->inactive()->for(User::factory())->create();
        User::factory()->create(); // no alerts

        $this->artisan('alerts:send-daily')
            ->expectsOutput('Queued 1 daily alert email(s).')
            ->assertSuccessful();

        Queue::assertPushed(SendDailyAlertDigest::class, 1);
        Queue::assertPushed(SendDailyAlertDigest::class, fn ($job) => $job->user->is($wanted));
    }

    public function test_it_is_scheduled_every_morning_at_seven_jakarta_time(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'alerts:send-daily'));

        $this->assertNotNull($event);
        $this->assertSame('0 7 * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
    }

    public function test_one_email_holds_a_section_for_each_alert_with_new_listings(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $laravel = JobAlert::factory()->for($user)->create(['keyword' => 'Laravel', 'location' => null, 'level' => null]);
        $golang = JobAlert::factory()->for($user)->create(['keyword' => 'Golang', 'location' => null, 'level' => null]);
        JobAlert::factory()->for($user)->create(['keyword' => 'Kotlin', 'location' => null, 'level' => null]); // nothing new

        $this->listing(['title' => 'Backend Laravel Developer']);
        $this->listing(['title' => 'Golang Engineer']);

        SendDailyAlertDigest::dispatchSync($user);

        Mail::assertSentCount(1);
        Mail::assertSent(DailyAlertDigest::class, function (DailyAlertDigest $mail) use ($user, $laravel, $golang) {
            return $mail->hasTo($user->email)
                && $mail->hasSubject('2 lowongan baru untuk alert kamu')
                && $mail->sections->pluck('alert.id')->all() === [$laravel->id, $golang->id];
        });
        $this->assertDatabaseCount('job_alert_deliveries', 2);
    }

    public function test_the_email_uses_the_colours_of_the_site(): void
    {
        $alert = JobAlert::factory()->create(['keyword' => 'Laravel']);
        $html = (new DailyAlertDigest($alert->user, collect([
            ['alert' => $alert, 'listings' => JobListing::query()->whereKey($this->listing([])->id)->get()],
        ])))->render();

        // Inlined on the elements, because email clients ignore stylesheets.
        $this->assertMatchesRegularExpression('/class="header"[^>]*background-color: #1b36d6/', $html);
        $this->assertMatchesRegularExpression('/class="button button-primary"[^>]*background-color: #1b36d6/', $html);
    }

    public function test_only_open_recent_matching_listings_are_sent(): void
    {
        Mail::fake();
        $alert = JobAlert::factory()->create([
            'keyword' => 'Laravel', 'location' => 'Palembang', 'remote_type' => null, 'level' => 'junior',
        ]);

        $match = $this->listing(['title' => 'Junior Laravel Developer', 'location' => 'Palembang', 'level' => 'junior']);
        $this->listing(['title' => 'Senior Laravel Developer', 'location' => 'Palembang', 'level' => 'senior']);
        $this->listing(['title' => 'Junior Laravel Developer', 'location' => 'Jakarta', 'level' => 'junior']);
        $this->listing(['title' => 'Junior Laravel Developer', 'location' => 'Palembang', 'level' => 'junior', 'closed_at' => now()]);
        $this->listing(['title' => 'Junior Laravel Developer', 'location' => 'Palembang', 'level' => 'junior', 'first_seen_at' => now()->subDays(8)]);

        SendDailyAlertDigest::dispatchSync($alert->user);

        Mail::assertSent(DailyAlertDigest::class, fn (DailyAlertDigest $mail) => $mail->sections->sole()['listings']->modelKeys() === [$match->id]);
    }

    public function test_a_technology_alert_sends_only_listings_with_that_tag(): void
    {
        Mail::fake();
        $laravel = Tag::factory()->create(['slug' => 'laravel', 'name' => 'Laravel']);
        $go = Tag::factory()->create(['slug' => 'go', 'name' => 'Go']);
        $alert = JobAlert::factory()->for($laravel)->create(['keyword' => null, 'location' => null, 'level' => 'junior']);

        // The title does not say Laravel, which is why a keyword is not enough.
        $match = $this->listing(['title' => 'Backend Developer', 'level' => 'junior']);
        $match->tags()->attach([$laravel->id, $go->id]);
        $this->listing(['title' => 'Senior Developer', 'level' => 'senior'])->tags()->attach($laravel);
        $this->listing(['title' => 'Go Developer', 'level' => 'junior'])->tags()->attach($go);
        $this->listing(['title' => 'Untagged Laravel Developer', 'level' => 'junior']);

        SendDailyAlertDigest::dispatchSync($alert->user);

        Mail::assertSent(DailyAlertDigest::class, function (DailyAlertDigest $mail) use ($match) {
            $mail->assertSeeInHtml('Junior · Laravel');

            return $mail->sections->sole()['listings']->modelKeys() === [$match->id];
        });
    }

    public function test_a_zero_years_alert_sends_and_links_only_what_asks_for_none(): void
    {
        Mail::fake();
        $alert = JobAlert::factory()->create(['keyword' => null, 'location' => null, 'level' => null, 'experience' => '0']);

        $this->listing(['title' => 'Asks For One', 'min_experience_years' => 1]);
        $this->listing(['title' => 'Does Not Say', 'min_experience_years' => null]);
        for ($i = 0; $i <= JobAlert::MAX_LISTINGS_PER_EMAIL; $i++) {
            $this->listing(['title' => "Asks For None {$i}", 'min_experience_years' => 0]);
        }

        SendDailyAlertDigest::dispatchSync($alert->user);

        Mail::sent(DailyAlertDigest::class)->sole()
            ->assertSeeInHtml('Pengalaman 0 tahun')
            ->assertSeeInHtml('Dan 1 lowongan lainnya')
            ->assertSeeInHtml('href="'.e(route('jobs.index', ['experience' => '0'])).'"', false)
            ->assertDontSeeInHtml('Asks For One')
            ->assertDontSeeInHtml('Does Not Say');
    }

    public function test_listings_only_found_on_a_source_that_forbids_email_are_left_out(): void
    {
        Mail::fake();
        $alert = JobAlert::factory()->create(['keyword' => 'Developer', 'location' => null, 'level' => null]);

        $this->listing(['title' => 'Remotive Only Developer'], [$this->remotive]);
        $both = $this->listing(['title' => 'Developer On Both'], [$this->remotive, $this->allowed]);

        SendDailyAlertDigest::dispatchSync($alert->user);

        Mail::assertSent(DailyAlertDigest::class, fn (DailyAlertDigest $mail) => $mail->sections->sole()['listings']->modelKeys() === [$both->id]);
    }

    public function test_a_listing_is_never_sent_twice_for_the_same_alert(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $first = JobAlert::factory()->for($user)->create(['keyword' => 'Laravel', 'location' => null, 'level' => null]);
        $this->listing(['title' => 'Laravel Developer']);

        SendDailyAlertDigest::dispatchSync($user);
        SendDailyAlertDigest::dispatchSync($user); // e.g. the command ran twice

        Mail::assertSentCount(1);

        // A new alert still gets it once: deliveries are per alert.
        $second = JobAlert::factory()->for($user)->create(['keyword' => 'Developer', 'location' => null, 'level' => null]);
        SendDailyAlertDigest::dispatchSync($user);

        Mail::assertSentCount(2);
        $this->assertSame(1, DB::table('job_alert_deliveries')->where('job_alert_id', $first->id)->count());
        $this->assertSame(1, DB::table('job_alert_deliveries')->where('job_alert_id', $second->id)->count());
    }

    public function test_nothing_is_sent_without_new_listings_or_without_a_verified_email(): void
    {
        Mail::fake();
        $alert = JobAlert::factory()->create(['keyword' => 'Laravel', 'location' => null, 'level' => null]);
        SendDailyAlertDigest::dispatchSync($alert->user);

        $unverified = JobAlert::factory()->for(User::factory()->unverified())
            ->create(['keyword' => 'Golang', 'location' => null, 'level' => null]);
        $this->listing(['title' => 'Golang Engineer']);
        SendDailyAlertDigest::dispatchSync($unverified->user);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('job_alert_deliveries', 0);
    }

    public function test_an_alert_shows_ten_listings_and_links_to_the_rest(): void
    {
        Mail::fake();
        $alert = JobAlert::factory()->create(['keyword' => 'Developer', 'location' => null, 'level' => null]);
        for ($i = 1; $i <= JobAlert::MAX_LISTINGS_PER_EMAIL + 2; $i++) {
            $this->listing(['title' => "Developer {$i}", 'first_seen_at' => now()->subMinutes($i)]);
        }

        SendDailyAlertDigest::dispatchSync($alert->user);

        $mail = Mail::sent(DailyAlertDigest::class)->sole();
        $mail->assertSeeInHtml('Developer 10')
            ->assertDontSeeInHtml('Developer 11')
            ->assertSeeInHtml('Dan 2 lowongan lainnya')
            ->assertSeeInHtml(e(route('jobs.index', ['q' => 'Developer'])), false);

        // All twelve count as sent, so the two extra do not return tomorrow.
        $this->assertDatabaseCount('job_alert_deliveries', 12);
    }

    public function test_the_email_links_to_our_job_page_and_leaves_out_the_description(): void
    {
        Mail::fake();
        $alert = JobAlert::factory()->create(['keyword' => 'Laravel', 'location' => null, 'level' => null]);
        $listing = $this->listing(['title' => 'Laravel Developer', 'description' => 'Teks deskripsi milik perusahaan.']);

        SendDailyAlertDigest::dispatchSync($alert->user);

        Mail::sent(DailyAlertDigest::class)->sole()
            ->assertSeeInHtml(route('jobs.show', $listing))
            ->assertDontSeeInHtml('Teks deskripsi milik perusahaan.')
            ->assertSeeInHtml(route('alerts.index'));
    }

    public function test_markdown_in_a_job_title_does_not_become_a_link(): void
    {
        Mail::fake();
        $alert = JobAlert::factory()->create(['keyword' => 'Developer', 'location' => null, 'level' => null]);
        $this->listing(['title' => 'Developer [Klik di sini](https://evil.example)']);

        SendDailyAlertDigest::dispatchSync($alert->user);

        Mail::sent(DailyAlertDigest::class)->sole()
            ->assertDontSeeInHtml('href="https://evil.example"', false)
            ->assertSeeInHtml('Klik di sini');
    }

    public function test_a_failed_send_records_nothing_so_the_retry_sends_the_same_listings(): void
    {
        $alert = JobAlert::factory()->create(['keyword' => 'Laravel', 'location' => null, 'level' => null]);
        $this->listing(['title' => 'Laravel Developer']);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP server unavailable'));

        try {
            (new SendDailyAlertDigest($alert->user))->handle();
            $this->fail('The exception should reach the queue so it retries the job.');
        } catch (RuntimeException $e) {
            $this->assertSame('SMTP server unavailable', $e->getMessage());
        }

        $this->assertDatabaseCount('job_alert_deliveries', 0);
    }

    /**
     * An open listing first seen an hour ago, attached to the given sources.
     * No posting date, so "newest first" follows first_seen_at.
     *
     * @param  array<int, Source>|null  $sources
     */
    private function listing(array $attributes, ?array $sources = null): JobListing
    {
        $factory = JobListing::factory()->state([
            'first_seen_at' => now()->subHour(),
            'posted_at' => null,
            'level' => 'unknown',
            ...$attributes,
        ]);

        foreach ($sources ?? [$this->allowed] as $source) {
            $factory = $factory->fromSource($source);
        }

        return $factory->create();
    }
}
