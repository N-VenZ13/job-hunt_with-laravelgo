<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_page_renders(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Lupa password?');
    }

    public function test_a_user_can_log_in_with_the_right_password(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->post(route('login'), ['email' => 'Budi@Example.com', 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_rejected_without_saying_which_part_was_wrong(): void
    {
        User::factory()->create(['email' => 'budi@example.com']);

        $this->from(route('login'))
            ->post(route('login'), ['email' => 'budi@example.com', 'password' => 'salah'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Email atau password salah.']);

        $this->assertGuest();
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        User::factory()->create(['email' => 'budi@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login'), ['email' => 'budi@example.com', 'password' => 'salah']);
        }

        // The sixth request in a minute is refused by the throttle middleware,
        // even with the right password, with our own 429 page.
        $this->post(route('login'), ['email' => 'budi@example.com', 'password' => 'password'])
            ->assertStatus(429)
            ->assertSee('Terlalu banyak percobaan');

        $this->assertGuest();
    }

    public function test_a_user_can_log_out(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('logout'))
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_the_header_shows_the_right_links(): void
    {
        $this->get('/')->assertSee('Masuk')->assertSee('Daftar')->assertDontSee('Keluar');

        $user = User::factory()->create(['name' => 'Budi Santoso']);
        $this->actingAs($user)->get('/')->assertSee('Budi Santoso')->assertSee('Keluar')->assertDontSee('>Daftar<', false);
    }
}
