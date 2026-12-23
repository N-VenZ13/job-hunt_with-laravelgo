<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_register_page_renders(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('Buat akun');
    }

    public function test_a_visitor_can_register_and_is_logged_in(): void
    {
        $this->post(route('register'), [
            'name' => 'Budi',
            'email' => 'Budi@Example.com',
            'password' => 'rahasia-panjang',
            'password_confirmation' => 'rahasia-panjang',
        ])->assertRedirect('/');

        $user = User::firstWhere('email', 'budi@example.com');
        $this->assertNotNull($user, 'email should be stored in lower case');
        $this->assertAuthenticatedAs($user);
        // Only the hash is stored, never the password itself.
        $this->assertNotSame('rahasia-panjang', $user->password);
        $this->assertTrue(Hash::check('rahasia-panjang', $user->password));
    }

    public function test_an_email_can_only_register_once_whatever_its_case(): void
    {
        User::factory()->create(['email' => 'budi@example.com']);

        $this->from(route('register'))->post(route('register'), [
            'name' => 'Budi Lagi',
            'email' => 'BUDI@example.com',
            'password' => 'rahasia-panjang',
            'password_confirmation' => 'rahasia-panjang',
        ])->assertRedirect(route('register'))
            ->assertSessionHasErrors(['email' => 'Email sudah terdaftar.']);

        $this->assertGuest();
    }

    public function test_the_password_must_be_confirmed_and_long_enough(): void
    {
        $this->post(route('register'), [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'pendek',
            'password_confirmation' => 'beda',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_logged_in_user_cannot_open_the_register_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('register'))
            ->assertRedirect('/');
    }

    public function test_a_password_never_ends_up_in_the_page_again(): void
    {
        $this->withSession(['_old_input' => ['email' => 'sari@example.com', 'password' => 'rahasia-sekali']])
            ->get(route('register'))
            ->assertSee('sari@example.com')
            ->assertDontSee('rahasia-sekali');
    }
}
