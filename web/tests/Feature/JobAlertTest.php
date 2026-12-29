<?php

namespace Tests\Feature;

use App\Models\JobAlert;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            ->assertSessionHasErrors(['filters' => 'Isi minimal satu: kata kunci, lokasi, pengalaman, level, tipe kerja, atau teknologi.']);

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

    public function test_zero_years_survives_from_the_job_list_to_the_saved_alert(): void
    {
        $user = User::factory()->create();
        $formUrl = route('alerts.create', ['experience' => '0']);

        // "0" is empty to PHP, so each of these steps could lose it.
        $this->get(route('jobs.index', ['experience' => 0]))->assertSee('href="'.e($formUrl).'"', false);
        $this->actingAs($user)->get($formUrl)
            ->assertSeeInOrder(['<select id="experience" name="experience"', '<option value="0" selected>0 tahun', '</select>'], false);
        $this->post(route('alerts.store'), ['experience' => '0', 'is_active' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('alerts.index'));

        $this->assertSame('0', $user->jobAlerts()->sole()->experience);
        $this->get(route('alerts.index'))
            ->assertSee('Pengalaman 0 tahun')
            ->assertSee('href="'.e(route('jobs.index', ['experience' => '0'])).'"', false);
    }

    public function test_any_experience_is_the_default_and_can_be_chosen_again(): void
    {
        $alert = JobAlert::factory()->create(['keyword' => 'Backend', 'location' => null, 'level' => null]);
        $this->actingAs($alert->user);

        // "Semua" and "0 tahun" are different choices.
        $this->get(route('alerts.edit', $alert))->assertDontSeeHtml('<option value="0" selected');
        $this->assertSame('Backend', $alert->fresh()->summary);

        $alert->update(['experience' => '2']);
        $this->assertSame('Backend · Pengalaman 2 tahun', $alert->fresh()->summary);

        $this->put(route('alerts.update', $alert), ['keyword' => 'Backend', 'experience' => ''])->assertSessionHasNoErrors();
        $this->assertNull($alert->fresh()->experience);
    }

    public function test_an_unknown_experience_is_rejected(): void
    {
        $user = User::factory()->create();

        foreach (['9', '-1', '00', 'nol', ['0']] as $value) {
            $this->actingAs($user)
                ->post(route('alerts.store'), ['keyword' => 'Backend', 'experience' => $value])
                ->assertSessionHasErrors('experience');
        }

        $this->assertDatabaseCount('job_alerts', 0);
    }

    public function test_a_technology_alone_is_enough_for_an_alert(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create();

        $this->actingAs($user)
            ->post(route('alerts.store'), ['keyword' => '', 'tag_id' => (string) $tag->id, 'is_active' => '1'])
            ->assertRedirect(route('alerts.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('job_alerts', ['user_id' => $user->id, 'keyword' => null, 'tag_id' => $tag->id]);
    }

    public function test_an_unknown_technology_is_rejected(): void
    {
        $user = User::factory()->create();

        foreach (['999999', 'laravel', ['1']] as $value) {
            $this->actingAs($user)
                ->post(route('alerts.store'), ['keyword' => 'Backend', 'tag_id' => $value])
                ->assertSessionHasErrors('tag_id');
        }

        $this->assertDatabaseCount('job_alerts', 0);
    }

    public function test_the_form_offers_every_technology_and_selects_the_current_one(): void
    {
        // Neither has a listing: an alert waits for ones still to come.
        $go = Tag::factory()->create(['name' => 'Go']);
        $laravel = Tag::factory()->create(['name' => 'Laravel']);
        $alert = JobAlert::factory()->for($laravel)->create();

        $this->actingAs($alert->user);

        foreach ([route('alerts.create', ['tag_id' => $laravel->id]), route('alerts.edit', $alert)] as $url) {
            $this->get($url)
                ->assertSeeHtml('<option value="'.$laravel->id.'" selected')
                ->assertSeeHtml('<option value="'.$go->id.'" >Go');
        }

        // A failed validation keeps what the user picked, not what was saved.
        $this->from(route('alerts.edit', $alert))
            ->followingRedirects()
            ->put(route('alerts.update', $alert), ['keyword' => str_repeat('a', 101), 'tag_id' => (string) $go->id])
            ->assertSeeHtml('<option value="'.$go->id.'" selected')
            ->assertSeeHtml('<option value="'.$laravel->id.'" >Laravel');
    }

    public function test_the_technology_can_be_cleared_again(): void
    {
        $alert = JobAlert::factory()->for(Tag::factory())->create(['keyword' => 'Backend']);

        $this->actingAs($alert->user)
            ->put(route('alerts.update', $alert), ['keyword' => 'Backend', 'tag_id' => ''])
            ->assertRedirect(route('alerts.index'));

        $this->assertNull($alert->fresh()->tag_id);
    }

    public function test_the_index_names_the_technology_without_a_query_per_alert(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create(['slug' => 'laravel', 'name' => 'Laravel']);
        JobAlert::factory()->count(3)->for($user)->for($tag)->create(['keyword' => 'Backend', 'location' => null, 'level' => null]);

        DB::enableQueryLog();
        $this->actingAs($user)->get(route('alerts.index'))
            ->assertSee('Backend · Laravel')
            ->assertSee(e(route('jobs.index', ['q' => 'Backend', 'tag' => 'laravel'])), false);

        $tagQueries = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'from "tags"'));
        // One for the names of the three alerts, one for the choices in the form.
        $this->assertCount(2, $tagQueries);
    }

    public function test_a_technology_used_by_an_alert_cannot_be_deleted(): void
    {
        // Otherwise a tag-only alert would be left without any filter and
        // match every new listing.
        $tag = Tag::factory()->create();
        JobAlert::factory()->for($tag)->create(['keyword' => null, 'location' => null, 'level' => null]);

        $this->expectException(QueryException::class);

        $tag->delete();
    }

    public function test_a_user_can_have_at_most_ten_alerts(): void
    {
        $user = User::factory()->create();
        JobAlert::factory()->count(JobAlert::MAX_PER_USER)->for($user)->create();
        JobAlert::factory()->count(3)->create(); // other users' alerts do not count

        $this->actingAs($user)->get(route('alerts.index'))
            ->assertSee('10 dari 10 alert terpakai')
            ->assertDontSee('Alert baru');
        $this->actingAs($user)->get(route('alerts.create'))
            ->assertForbidden()
            ->assertSee('Kamu sudah punya 10 alert');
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

    public function test_an_alert_can_be_added_from_the_index(): void
    {
        $user = User::factory()->create();
        JobAlert::factory()->for($user)->create(['keyword' => 'Laravel']);
        $go = Tag::factory()->create(['name' => 'Go']);

        // The form is empty: it must not pick up values from the alerts listed beside it.
        $this->actingAs($user)->get(route('alerts.index'))
            ->assertSee('1 dari 10 alert terpakai')
            ->assertSeeInOrder(['Alert baru', 'action="'.route('alerts.store').'"', $go->name], false)
            ->assertDontSee('value="Laravel"', false)
            ->assertDontSee('value="PUT"', false);

        // A failed validation comes back here, with the reason marked for the script that focuses it.
        $this->actingAs($user)->from(route('alerts.index'))->followingRedirects()
            ->post(route('alerts.store'), ['is_active' => '1'])
            ->assertSee('dari 10 alert terpakai')
            ->assertSeeInOrder(['role="alert"', 'Isi minimal satu'], false);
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
