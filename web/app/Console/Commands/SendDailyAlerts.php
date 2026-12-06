<?php

namespace App\Console\Commands;

use App\Jobs\SendDailyAlertDigest;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Only queues the work: one job per user, run by `php artisan queue:work`.
 * The command itself finishes in moments however many users there are, and
 * a failing email is retried on its own instead of stopping everyone else's.
 */
#[Signature('alerts:send-daily')]
#[Description('Queue the daily alert email for every verified user with an active alert')]
class SendDailyAlerts extends Command
{
    public function handle(): int
    {
        $queued = 0;

        User::query()
            ->whereNotNull('email_verified_at')
            ->whereHas('jobAlerts', fn ($q) => $q->where('is_active', true))
            ->lazyById(100)
            ->each(function (User $user) use (&$queued): void {
                SendDailyAlertDigest::dispatch($user);
                $queued++;
            });

        $this->info("Queued {$queued} daily alert email(s).");

        return self::SUCCESS;
    }
}
