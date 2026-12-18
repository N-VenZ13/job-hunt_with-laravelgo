<?php

namespace Tests\Feature;

use App\Models\ManualListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ManualListingAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 01:00 on 19 December in Jakarta, while it is still the 18th in UTC.
        $this->travelTo('2026-12-18 18:00:00');
    }

    private function input(array $overrides = []): array
    {
        return [
            'title' => 'Junior Web Developer',
            'company' => 'Contoh Digital',
            'location' => 'Palembang, Indonesia',
            'remote_type' => 'onsite',
            'level' => 'junior',
            'salary' => 'Rp 5.000.000 - 7.000.000 / bulan',
            'description' => "Membuat website dengan Laravel.\r\nTerbuka untuk fresh graduate.",
            'url' => 'https://example.com/karier/web-developer',
            'last_day' => '2027-01-17',
            ...$overrides,
        ];
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $listing = ManualListing::factory()->create();

        $this->get(route('admin.listings.index'))->assertRedirect(route('login'));
        $this->post(route('admin.listings.store'), $this->input())->assertRedirect(route('login'));
        $this->delete(route('admin.listings.destroy', $listing))->assertRedirect(route('login'));

        $this->assertDatabaseCount('manual_listings', 1);
    }

    public function test_other_users_get_a_404_on_every_page(): void
    {
        $listing = ManualListing::factory()->create(['title' => 'Asli']);
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.listings.index'))->assertNotFound();
        $this->get(route('admin.listings.create'))->assertNotFound();
        $this->post(route('admin.listings.store'), $this->input())->assertNotFound();
        $this->get(route('admin.listings.edit', $listing))->assertNotFound();
        $this->put(route('admin.listings.update', $listing), $this->input())->assertNotFound();
        $this->delete(route('admin.listings.destroy', $listing))->assertNotFound();

        $this->assertSame('Asli', ManualListing::sole()->title);
    }

    public function test_only_admins_see_the_menu_link(): void
    {
        $this->get(route('jobs.index'))->assertDontSee('Kelola lowongan');
        $this->actingAs(User::factory()->create())->get(route('jobs.index'))->assertDontSee('Kelola lowongan');
        $this->actingAs(User::factory()->admin()->create())->get(route('jobs.index'))->assertSee('Kelola lowongan');
    }

    public function test_an_admin_can_add_a_listing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('admin.listings.create'))->assertOk()->assertSee('value="2027-01-18"', false);

        $this->post(route('admin.listings.store'), $this->input())
            ->assertRedirect(route('admin.listings.index'))
            ->assertSessionHas('status');

        $listing = ManualListing::sole();
        $this->assertSame('Junior Web Developer', $listing->title);
        $this->assertSame("Membuat website dengan Laravel.\nTerbuka untuk fresh graduate.", $listing->description);
        // The whole 17th in Jakarta counts: it ends at 17:00 UTC.
        $this->assertSame('2027-01-17 17:00:00', $listing->expires_at->utc()->toDateTimeString());

        $this->get(route('admin.listings.index'))
            ->assertSee('Junior Web Developer')
            ->assertSee('Berlaku sampai 17 Januari 2027');
    }

    public function test_optional_fields_may_be_empty(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.listings.store'), $this->input(['remote_type' => '', 'level' => '', 'salary' => '']))
            ->assertSessionHasNoErrors();

        $listing = ManualListing::sole();
        $this->assertNull($listing->remote_type);
        $this->assertNull($listing->level);
        $this->assertNull($listing->salary);
    }

    public static function invalidInput(): array
    {
        return [
            'no title' => ['title', ''],
            'no company' => ['company', ''],
            'no location' => ['location', ''],
            'no description' => ['description', ''],
            'no link' => ['url', ''],
            'script link' => ['url', 'javascript:alert(1)'],
            'ftp link' => ['url', 'ftp://example.com/job'],
            'unknown level' => ['level', 'wizard'],
            'unknown remote type' => ['remote_type', 'moon'],
            'title too long' => ['title', str_repeat('a', 151)],
            'no last day' => ['last_day', ''],
            'not a date' => ['last_day', 'besok'],
            // Today in UTC, but already yesterday in Jakarta.
            'last day passed' => ['last_day', '2026-12-18'],
            'too far ahead' => ['last_day', '2027-03-20'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(string $field, string $value): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.listings.store'), $this->input([$field => $value]))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('manual_listings', 0);
    }

    public function test_the_first_and_last_allowed_day_are_accepted(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['2026-12-19', '2027-03-19'] as $day) {
            $this->post(route('admin.listings.store'), $this->input(['last_day' => $day]))->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('manual_listings', 2);
    }

    public function test_an_admin_can_edit_a_listing(): void
    {
        $listing = ManualListing::factory()->create(['expires_at' => ManualListing::expiryAfter('2027-01-05')]);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.listings.edit', $listing))->assertOk()->assertSee('value="2027-01-05"', false);

        $this->put(route('admin.listings.update', $listing), $this->input(['title' => 'Web Developer', 'last_day' => '2027-02-01']))
            ->assertRedirect(route('admin.listings.index'));

        $listing->refresh();
        $this->assertSame('Web Developer', $listing->title);
        $this->assertSame('2027-02-01', $listing->last_day->toDateString());
    }

    public function test_an_admin_can_delete_a_listing(): void
    {
        [$gone, $kept] = ManualListing::factory()->count(2)->create();

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('admin.listings.destroy', $gone))
            ->assertRedirect(route('admin.listings.index'));

        $this->assertTrue($kept->is(ManualListing::sole()));
    }

    public function test_the_list_marks_expired_listings(): void
    {
        ManualListing::factory()->create(['expires_at' => ManualListing::expiryAfter('2026-12-18')]);
        ManualListing::factory()->create(['expires_at' => ManualListing::expiryAfter('2026-12-19')]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.listings.index'))
            ->assertSee('Berakhir 18 Desember 2026')
            ->assertSee('Berlaku sampai 19 Desember 2026');
    }
}
