<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registering_sends_a_verification_email(): void
    {
        Notification::fake();

        $this->post(route('register'), [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'rahasia-panjang',
            'password_confirmation' => 'rahasia-panjang',
        ]);

        $user = User::firstWhere('email', 'budi@example.com');
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_the_signed_link_verifies_the_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($user))
            ->assertRedirect('/alerts?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user)->get('/alerts?verified=1')->assertSee('Email terverifikasi');
    }

    public function test_a_link_for_another_address_or_with_a_changed_signature_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $wrongHash = $this->verificationUrl($user, hash: sha1('orang-lain@example.com'));
        $this->actingAs($user)->get($wrongHash)->assertForbidden();

        $tampered = str_replace('signature=', 'signature=x', $this->verificationUrl($user));
        $this->actingAs($user)->get($tampered)->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_link_can_be_sent_again(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->from(route('alerts.index'))
            ->post(route('verification.send'))
            ->assertRedirect(route('alerts.index'));

        Notification::assertSentTo($user, VerifyEmail::class);
        $this->actingAs($user)->get(route('alerts.index'))
            ->assertSee('Tautan verifikasi baru sudah dikirim')
            ->assertDontSee('verification-link-sent');
    }

    public function test_the_alerts_page_warns_only_unverified_users(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('alerts.index'))
            ->assertSee('belum diverifikasi');

        $this->actingAs(User::factory()->create())
            ->get(route('alerts.index'))
            ->assertDontSee('belum diverifikasi');
    }

    public function test_the_notice_page_is_for_unverified_users_only(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Kirim ulang tautan verifikasi');

        $this->actingAs(User::factory()->create())
            ->get(route('verification.notice'))
            ->assertRedirect('/alerts');
    }

    private function verificationUrl(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => $hash ?? sha1($user->getEmailForVerification()),
        ]);
    }
}
