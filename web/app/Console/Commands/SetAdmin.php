<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The only way to become an admin: whoever can run this already has access
 * to the server, so the website needs no "make admin" form to protect.
 */
#[Signature('users:admin {email : Email of a registered user} {--revoke : Take the admin right away}')]
#[Description('Give a user the admin right, or take it away')]
class SetAdmin extends Command
{
    public function handle(): int
    {
        // Fortify stores emails in lowercase.
        $email = mb_strtolower(trim($this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No user with email {$email}. Register on the website first.");

            return self::FAILURE;
        }

        $isAdmin = ! $this->option('revoke');
        // forceFill, because is_admin is left out of the model's fillable list.
        $user->forceFill(['is_admin' => $isAdmin])->save();

        $this->info($isAdmin ? "{$user->email} is now an admin." : "{$user->email} is no longer an admin.");

        return self::SUCCESS;
    }
}
