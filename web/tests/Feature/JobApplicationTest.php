<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $job = JobListing::factory()->create();
        $application = JobApplication::factory()->create();

        $this->get(route('applications.index'))->assertRedirect(route('login'));
        $this->post(route('applications.store'), ['job_listing_id' => $job->id])->assertRedirect(route('login'));
        $this->put(route('applications.update', $application), ['status' => 'offer'])->assertRedirect(route('login'));
        $this->delete(route('applications.destroy', $application))->assertRedirect(route('login'));

        $this->assertDatabaseCount('applications', 1);
    }

    public function test_a_user_can_save_a_job_and_goes_back_to_where_they_were(): void
    {
        $user = User::factory()->create();
        $job = JobListing::factory()->create();
        $listUrl = route('jobs.index', ['q' => 'Laravel', 'page' => 2]);

        $this->actingAs($user)->from($listUrl)
            ->post(route('applications.store'), ['job_listing_id' => $job->id])
            ->assertRedirect($listUrl)
            ->assertSessionHas('status', 'Lowongan disimpan ke tracker.');

        $this->assertDatabaseHas('applications', [
            'user_id' => $user->id,
            'job_listing_id' => $job->id,
            'status' => 'saved',
        ]);
    }

    public function test_saving_a_tracked_job_again_keeps_the_single_row_and_its_status(): void
    {
        $application = JobApplication::factory()->status(ApplicationStatus::Interview)->create();

        $this->actingAs($application->user)
            ->post(route('applications.store'), ['job_listing_id' => $application->job_listing_id])
            ->assertSessionHas('status', 'Lowongan ini sudah ada di tracker Anda.');

        $this->assertDatabaseCount('applications', 1);
        $this->assertSame(ApplicationStatus::Interview, $application->fresh()->status);
    }

    public function test_the_database_refuses_a_second_row_for_the_same_user_and_job(): void
    {
        $application = JobApplication::factory()->create();

        $this->expectException(QueryException::class);

        // Bypasses firstOrCreate, like two requests arriving at the same moment.
        JobApplication::factory()->create([
            'user_id' => $application->user_id,
            'job_listing_id' => $application->job_listing_id,
        ]);
    }

    public function test_a_closed_job_can_still_be_tracked(): void
    {
        $job = JobListing::factory()->closed()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('applications.store'), ['job_listing_id' => $job->id])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('applications', 1);
    }

    public function test_saving_needs_an_existing_job(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('applications.store'), ['job_listing_id' => 999999])
            ->assertSessionHasErrors('job_listing_id');

        $this->assertDatabaseCount('applications', 0);
    }

    public function test_status_and_notes_can_be_updated(): void
    {
        $application = JobApplication::factory()->create();

        $this->actingAs($application->user)
            ->put(route('applications.update', $application), [
                'status' => 'interview',
                'notes' => 'Interview teknis Senin 10.00 dengan Pak Andi.',
            ])->assertSessionHas('status', 'Status lamaran diperbarui.');

        $application->refresh();
        $this->assertSame(ApplicationStatus::Interview, $application->status);
        $this->assertSame('Interview teknis Senin 10.00 dengan Pak Andi.', $application->notes);
    }

    public function test_the_quick_status_form_keeps_the_notes(): void
    {
        $application = JobApplication::factory()->create(['notes' => 'HR: Bu Rina']);

        // The tracker page sends only the status.
        $this->actingAs($application->user)
            ->put(route('applications.update', $application), ['status' => 'applied']);

        $application->refresh();
        $this->assertSame(ApplicationStatus::Applied, $application->status);
        $this->assertSame('HR: Bu Rina', $application->notes);

        // Emptying the textarea on the job page does clear them.
        $this->actingAs($application->user)
            ->put(route('applications.update', $application), ['status' => 'applied', 'notes' => '']);
        $this->assertNull($application->fresh()->notes);
    }

    public function test_unknown_statuses_and_overlong_notes_are_rejected(): void
    {
        $application = JobApplication::factory()->create();

        $this->actingAs($application->user)
            ->put(route('applications.update', $application), [
                'status' => 'hired',
                'notes' => str_repeat('a', JobApplication::NOTES_MAX_LENGTH + 1),
            ])->assertSessionHasErrors(['status', 'notes']);

        $this->assertSame(ApplicationStatus::Saved, $application->fresh()->status);
    }

    public function test_someone_elses_application_looks_like_it_does_not_exist(): void
    {
        $application = JobApplication::factory()->create(['notes' => 'rahasia']);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->put(route('applications.update', $application), ['status' => 'rejected', 'notes' => 'diubah'])
            ->assertNotFound();
        $this->actingAs($stranger)->delete(route('applications.destroy', $application))->assertNotFound();

        $application->refresh();
        $this->assertSame(ApplicationStatus::Saved, $application->status);
        $this->assertSame('rahasia', $application->notes);
    }

    public function test_a_user_can_remove_a_job_from_the_tracker(): void
    {
        $application = JobApplication::factory()->create();

        $this->actingAs($application->user)
            ->delete(route('applications.destroy', $application))
            ->assertSessionHas('status', 'Lowongan dihapus dari tracker.');

        $this->assertModelMissing($application);
        $this->assertModelExists($application->jobListing);
    }

    public function test_the_tracker_page_lists_own_applications_by_status(): void
    {
        $user = User::factory()->create();
        JobApplication::factory()->for($user)->status(ApplicationStatus::Applied)
            ->for(JobListing::factory()->closed()->state(['title' => 'Backend Laravel']))->create();
        JobApplication::factory()->for($user)->status(ApplicationStatus::Interview)
            ->for(JobListing::factory()->state(['title' => 'Golang Engineer']))->create();
        JobApplication::factory()->for(JobListing::factory()->state(['title' => 'Lowongan Orang Lain']))->create();

        $this->actingAs($user)->get(route('applications.index'))
            ->assertOk()
            ->assertSee('Backend Laravel')
            ->assertSee('Golang Engineer')
            ->assertSee('Lowongan ditutup')
            ->assertSee('Semua (2)')
            ->assertSee('Dilamar (1)')
            ->assertSee('Tawaran (0)')
            ->assertDontSee('Lowongan Orang Lain');

        $this->actingAs($user)->get(route('applications.index', ['status' => 'interview']))
            ->assertSee('Golang Engineer')
            ->assertDontSee('Backend Laravel');

        // An unknown status is ignored rather than an error.
        $this->actingAs($user)->get(route('applications.index', ['status' => 'hired']))
            ->assertOk()
            ->assertSee('Backend Laravel')
            ->assertSee('Golang Engineer');
    }

    public function test_tracker_page_query_count_does_not_grow_with_the_rows(): void
    {
        $user = User::factory()->create();

        JobApplication::factory()->count(2)->for($user)->create();
        $few = $this->countQueries(fn () => $this->actingAs($user)->get(route('applications.index'))->assertOk());

        JobApplication::factory()->count(10)->for($user)->create();
        $many = $this->countQueries(fn () => $this->actingAs($user)->get(route('applications.index'))->assertOk());

        $this->assertSame($few, $many, 'Each row must not load its job with its own query (N+1).');
    }

    public function test_the_job_list_shows_the_users_own_tracker_state(): void
    {
        $user = User::factory()->create();
        $tracked = JobListing::factory()->create(['title' => 'Sudah Dilacak']);
        JobListing::factory()->create(['title' => 'Belum Dilacak']);
        JobApplication::factory()->for($user)->for($tracked)->status(ApplicationStatus::Applied)->create();
        JobApplication::factory()->for($tracked)->status(ApplicationStatus::Offer)->create(); // someone else

        $this->get(route('jobs.index'))->assertDontSee('+ Simpan'); // guests get no button

        $html = $this->actingAs($user)->get(route('jobs.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Dilamar', $html);
        $this->assertStringNotContainsString('Tawaran', $html);
        $this->assertSame(1, substr_count($html, '+ Simpan'));
    }

    public function test_job_list_query_count_does_not_grow_for_a_logged_in_user(): void
    {
        $user = User::factory()->create();

        JobApplication::factory()->count(2)->for($user)->create();
        $few = $this->countQueries(fn () => $this->actingAs($user)->get(route('jobs.index'))->assertOk());

        JobApplication::factory()->count(10)->for($user)->create();
        $many = $this->countQueries(fn () => $this->actingAs($user)->get(route('jobs.index'))->assertOk());

        $this->assertSame($few, $many, 'Tracker state must be eager loaded (N+1).');
    }

    public function test_the_job_page_offers_the_tracker_form(): void
    {
        $job = JobListing::factory()->create();

        $this->get(route('jobs.show', $job))
            ->assertSee('untuk menyimpan lowongan ini')
            ->assertDontSee('Simpan ke tracker');

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('jobs.show', $job))->assertSee('Simpan ke tracker');

        JobApplication::factory()->for($user)->for($job)
            ->status(ApplicationStatus::Interview)
            ->create(['notes' => 'Bawa portofolio']);

        $this->actingAs($user)->get(route('jobs.show', $job))
            ->assertSee('Di tracker Anda')
            ->assertSee('value="interview" selected', false)
            ->assertSee('Bawa portofolio')
            ->assertDontSee('Simpan ke tracker');
    }

    public function test_a_guest_comes_back_to_the_job_after_logging_in(): void
    {
        $job = JobListing::factory()->create();
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->get(route('jobs.show', $job))->assertSee(route('jobs.track', $job));
        $this->get(route('jobs.track', $job))->assertRedirect(route('login'));

        $this->post(route('login'), ['email' => 'budi@example.com', 'password' => 'password'])
            ->assertRedirect(route('jobs.track', $job));
        $this->actingAs($user)->get(route('jobs.track', $job))
            ->assertRedirect(route('jobs.show', $job).'#tracker');
    }

    public function test_a_guest_who_registers_also_comes_back_to_the_job(): void
    {
        $job = JobListing::factory()->create();

        $this->get(route('jobs.track', $job))->assertRedirect(route('login'));

        $this->post(route('register'), [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'rahasia-panjang',
            'password_confirmation' => 'rahasia-panjang',
        ])->assertRedirect(route('jobs.track', $job));
    }

    public function test_a_tracked_job_cannot_be_deleted_but_an_untracked_one_can(): void
    {
        $untracked = JobListing::factory()->create();
        $untracked->delete();
        $this->assertModelMissing($untracked);

        $application = JobApplication::factory()->create();

        $this->expectException(QueryException::class);
        $application->jobListing->delete();
    }

    public function test_applications_are_removed_together_with_their_user(): void
    {
        $application = JobApplication::factory()->create();

        $application->user->delete();

        $this->assertModelMissing($application);
    }

    private function countQueries(callable $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
