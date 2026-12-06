<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const SENT = 'Jika email tersebut terdaftar, tautan untuk membuat password baru sudah kami kirim.';

    public function test_a_registered_user_gets_a_reset_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'budi@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::SENT);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_an_unknown_email_gets_exactly_the_same_answer(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'tidak-ada@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::SENT)
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_the_emailed_link_lets_the_user_set_a_new_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'budi@example.com']);
        $this->post(route('password.email'), ['email' => 'budi@example.com']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get(route('password.reset', ['token' => $token, 'email' => 'budi@example.com']))
            ->assertOk()
            ->assertSee('value="budi@example.com"', false);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'budi@example.com',
            'password' => 'password-baru-panjang',
            'password_confirmation' => 'password-baru-panjang',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Password Anda sudah diganti. Silakan masuk.');

        $this->assertTrue(Hash::check('password-baru-panjang', $user->fresh()->password));
    }

    public function test_an_invalid_token_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->post(route('password.update'), [
            'token' => 'bukan-token-asli',
            'email' => 'budi@example.com',
            'password' => 'password-baru-panjang',
            'password_confirmation' => 'password-baru-panjang',
        ])->assertSessionHasErrors(['email' => 'Tautan reset password tidak valid atau sudah kedaluwarsa.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
