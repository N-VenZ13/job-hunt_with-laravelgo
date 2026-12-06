<?php

namespace Tests\Feature;

use App\Models\JobAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('alerts.index'))->assertRedirect(route('login'));
        $this->get(route('alerts.create'))->assertRedirect(route('login'));
        $this->post(route('alerts.store'), ['keyword' => 'Laravel'])->assertRedirect(route('login'));

        $this->assertDatabaseCount('job_alerts', 0);
    }

    public function test_a_guest_saving_a_search_comes_back_to_the_form_after_login(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);
        $formUrl = route('alerts.create', ['keyword' => 'Laravel', 'level' => 'junior']);

        $this->get($formUrl)->assertRedirect(route('login'));

        $this->post(route('login'), ['email' => 'budi@example.com', 'password' => 'password'])
            ->assertRedirect($formUrl);
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_job_list_offers_to_save_the_current_search(): void
    {
        $this->get(route('jobs.index'))->assertDontSee('Simpan pencarian ini sebagai alert');

        $link = e(route('alerts.create', ['keyword' => 'Laravel', 'remote_type' => 'remote']));
        $this->get(route('jobs.index', ['q' => 'Laravel', 'remote' => 'remote']))
            ->assertSee('Simpan pencarian ini sebagai alert')
            ->assertSee('href="'.$link.'"', false);
    }

    public function test_the_create_form_is_prefilled_from_the_query_string(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('alerts.create', ['keyword' => 'Laravel', 'location' => 'Palembang']))
            ->assertOk()
            ->assertSee('value="Laravel"', false)
            ->assertSee('value="Palembang"', false);
    }

    public function test_a_user_can_create_an_alert(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('alerts.store'), [
            'keyword' => '  Laravel ',
            'location' => 'Palembang',
            'remote_type' => 'remote',
            'level' => 'junior',
            'is_active' => '1',
        ])->assertRedirect(route('alerts.index'))
            ->assertSessionHas('status', 'Alert disimpan.');

        $this->assertDatabaseHas('job_alerts', [
            'user_id' => $user->id,
            'keyword' => 'Laravel', // trimmed by the TrimStrings middleware
            'location' => 'Palembang',
            'remote_type' => 'remote',
            'level' => 'junior',
            'is_active' => true,
        ]);
    }

    public function test_an_alert_needs_at_least_one_filter(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('alerts.store'), ['keyword' => '   ', 'location' => '', 'is_active' => '1'])
            ->assertSessionHasErrors(['filters' => 'Isi minimal satu: kata kunci, lokasi, tipe kerja, atau level.']);

        $this->assertDatabaseCount('job_alerts', 0);
    }

    public function test_values_the_job_list_does_not_know_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('alerts.store'), [
                'keyword' => str_repeat('a', 101),
                'remote_type' => 'mars',
                'level' => 'ceo',
            ])->assertSessionHasErrors(['keyword', 'remote_type', 'level']);

        $this->assertDatabaseCount('job_alerts', 0);
    }

    public function test_a_user_can_have_at_most_ten_alerts(): void
    {
        $user = User::factory()->create();
        JobAlert::factory()->count(JobAlert::MAX_PER_USER)->for($user)->create();
        JobAlert::factory()->count(3)->create(); // other users' alerts do not count

        $this->actingAs($user)->get(route('alerts.index'))->assertDontSee('Tambah alert');
        $this->actingAs($user)->get(route('alerts.create'))
            ->assertForbidden()
            ->assertSee('Anda sudah punya 10 alert');
        $this->actingAs($user)->post(route('alerts.store'), ['keyword' => 'Go'])->assertForbidden();

        $this->assertSame(JobAlert::MAX_PER_USER, $user->jobAlerts()->count());
    }

    public function test_the_index_lists_only_the_users_own_alerts(): void
    {
        $user = User::factory()->create();
        JobAlert::factory()->for($user)->create(['keyword' => 'Laravel', 'location' => 'Palembang', 'level' => 'junior']);
        JobAlert::factory()->create(['keyword' => 'Rahasia Orang Lain']);

        $this->actingAs($user)->get(route('alerts.index'))
            ->assertOk()
            ->assertSee('Laravel · Palembang · Junior')
            ->assertSee(e(route('jobs.index', ['q' => 'Laravel', 'location' => 'Palembang', 'level' => 'junior'])), false)
            ->assertDontSee('Rahasia Orang Lain');
    }

    public function test_the_edit_form_shows_the_saved_values(): void
    {
        $alert = JobAlert::factory()->create(['keyword' => 'Laravel', 'location' => 'Palembang']);

        $this->actingAs($alert->user)->get(route('alerts.edit', $alert))
            ->assertOk()
            ->assertSee('value="Laravel"', false)
            ->assertSee('value="Palembang"', false)
            ->assertSee('checked', false);
    }

    public function test_an_unticked_box_stays_unticked_after_a_failed_validation(): void
    {
        $alert = JobAlert::factory()->create(['is_active' => true]);

        // A browser sends nothing for an unticked box, so the form needs a
        // hidden "0" placed before the checkbox (a ticked box overrides it).
        $this->actingAs($alert->user)->get(route('alerts.edit', $alert))->assertSeeInOrder([
            '<input type="hidden" name="is_active" value="0">',
            '<input type="checkbox" name="is_active" value="1"',
        ], false);

        // What the browser then sends, and the form after the failed validation.
        $this->actingAs($alert->user)
            ->from(route('alerts.edit', $alert))
            ->followingRedirects()
            ->put(route('alerts.update', $alert), ['keyword' => '', 'is_active' => '0'])
            ->assertSee('Isi minimal satu')
            ->assertDontSee('checked', false);
    }

    public function test_a_user_can_update_and_pause_an_alert(): void
    {
        $alert = JobAlert::factory()->create(['keyword' => 'Laravel']);

        // No is_active field: an unticked checkbox is not sent at all.
        $this->actingAs($alert->user)->put(route('alerts.update', $alert), ['keyword' => 'Go', 'level' => 'intern'])
            ->assertRedirect(route('alerts.index'));

        $alert->refresh();
        $this->assertSame('Go', $alert->keyword);
        $this->assertSame('intern', $alert->level);
        $this->assertFalse($alert->is_active);
    }

    public function test_a_user_can_delete_an_alert(): void
    {
        $alert = JobAlert::factory()->create();

        $this->actingAs($alert->user)->delete(route('alerts.destroy', $alert))
            ->assertRedirect(route('alerts.index'));

        $this->assertModelMissing($alert);
    }

    public function test_someone_elses_alert_looks_like_it_does_not_exist(): void
    {
        $alert = JobAlert::factory()->create(['keyword' => 'Laravel']);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('alerts.edit', $alert))->assertNotFound();
        $this->actingAs($stranger)->put(route('alerts.update', $alert), ['keyword' => 'Diubah'])->assertNotFound();
        $this->actingAs($stranger)->delete(route('alerts.destroy', $alert))->assertNotFound();

        $this->assertSame('Laravel', $alert->fresh()->keyword);
    }

    public function test_alerts_are_removed_together_with_their_user(): void
    {
        $alert = JobAlert::factory()->create();

        $alert->user->delete();

        $this->assertModelMissing($alert);
    }
}
