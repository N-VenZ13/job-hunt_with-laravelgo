<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_header_shows_the_site_name_from_the_config(): void
    {
        config(['app.name' => 'Situs Contoh']);

        $this->get(route('jobs.index'))
            ->assertSee('<title>Situs Contoh</title>', false)
            ->assertSeeInOrder(['</svg>', 'Situs Contoh', '</a>'], false);
    }

    public function test_the_phone_menu_opens_the_navigation(): void
    {
        // The button and the menu are tied together only by this id.
        $this->get(route('jobs.index'))
            ->assertSee('popovertarget="menu"', false)
            ->assertSee('<nav id="menu" popover', false)
            ->assertSee('popovertarget="menu" popovertargetaction="hide"', false);
    }

    public function test_the_current_page_is_marked_in_the_navigation(): void
    {
        $marked = fn (string $url): int => preg_match_all('/<a href="'.preg_quote($url, '/').'"\s+aria-current="page"/', $this->get(route('stats'))->getContent());

        $this->assertSame(1, $marked(route('stats')));
        $this->assertSame(0, $marked(route('login')));
    }

    public function test_guests_and_users_get_their_own_links(): void
    {
        $this->get(route('stats'))->assertSee('Masuk')->assertSee('Daftar')->assertDontSee('Lamaran saya');

        $this->actingAs(User::factory()->create(['name' => 'Sari']))->get(route('stats'))
            ->assertSee(['Lamaran saya', 'Alert saya', 'Sari', 'Keluar'])
            ->assertDontSee('Kelola lowongan')
            ->assertDontSee(route('register'));
    }
}
