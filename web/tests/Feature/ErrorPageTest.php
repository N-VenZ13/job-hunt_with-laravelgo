<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_addresses_and_listings_share_one_404_page(): void
    {
        foreach (['/tidak-ada', route('jobs.show', 999)] as $url) {
            $this->get($url)
                ->assertNotFound()
                ->assertSee('Halaman ini tidak ada')
                ->assertSee('Ke daftar lowongan')
                ->assertDontSee('No query results');
        }
    }

    public function test_the_404_page_still_knows_who_is_logged_in(): void
    {
        // The cookie proves the session was started, which an unknown address
        // does not do by itself. Logging in alone would prove nothing here:
        // tests keep the user in memory between requests.
        $this->actingAs(User::factory()->create(['name' => 'Sari']))->get('/tidak-ada')
            ->assertNotFound()
            ->assertCookie(config('session.cookie'))
            ->assertSee('Sari')
            ->assertSee('Keluar');
    }

    public function test_an_expired_form_explains_what_to_do(): void
    {
        // The CSRF check is off in tests, so throw what it would throw.
        Route::middleware('web')->post('/expired', fn () => throw new TokenMismatchException);

        $this->post('/expired')->assertStatus(419)->assertSee('sudah kedaluwarsa')->assertSee('muat ulang');
    }
}
