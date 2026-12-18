<?php

namespace Tests\Feature;

use App\Models\ManualListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AdminRightTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_gives_and_takes_the_admin_right(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);
        $other = User::factory()->create();

        $this->artisan('users:admin', ['email' => ' Budi@Example.com '])->assertSuccessful();
        $this->assertTrue($user->refresh()->is_admin);
        $this->assertFalse($other->refresh()->is_admin);

        $this->artisan('users:admin', ['email' => 'budi@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->refresh()->is_admin);
    }

    public function test_the_command_fails_for_an_unknown_email(): void
    {
        $this->artisan('users:admin', ['email' => 'nobody@example.com'])
            ->expectsOutputToContain('Register on the website first')
            ->assertFailed();
    }

    public function test_registering_cannot_make_an_admin(): void
    {
        $this->post(route('register'), [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'is_admin' => '1',
        ]);

        $this->assertFalse(User::query()->where('email', 'budi@example.com')->sole()->is_admin);
    }

    public function test_the_admin_right_is_not_mass_assignable(): void
    {
        $this->assertNotTrue((new User)->fill(['name' => 'Budi', 'is_admin' => true])->is_admin);
    }

    public function test_only_admins_may_manage_manual_listings(): void
    {
        $listing = ManualListing::factory()->create();
        $admin = Gate::forUser(User::factory()->admin()->create());
        $user = Gate::forUser(User::factory()->create());

        foreach (['viewAny' => ManualListing::class, 'create' => ManualListing::class, 'update' => $listing, 'delete' => $listing] as $ability => $target) {
            $this->assertTrue($admin->allows($ability, $target), "admin: {$ability}");

            // 404, so a visitor cannot tell the admin pages exist.
            $denied = $user->inspect($ability, $target);
            $this->assertTrue($denied->denied(), "user: {$ability}");
            $this->assertSame(404, $denied->status(), "user: {$ability}");
        }
    }
}
