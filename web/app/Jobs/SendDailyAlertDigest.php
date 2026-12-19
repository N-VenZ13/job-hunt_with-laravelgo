<?php

namespace App\Jobs;

use App\Mail\DailyAlertDigest;
use App\Models\JobAlert;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * One user's daily email: a section per active alert with new listings.
 * Users without anything new get no email at all.
 */
class SendDailyAlertDigest implements ShouldQueue
{
    use Queueable;

    // A mail server hiccup is retried after 1 and then 5 minutes.
    public int $tries = 3;

    public array $backoff = [60, 300];

    // The user may delete their account between dispatch and run.
    public bool $deleteWhenMissingModels = true;

    public function __construct(public User $user) {}

    public function handle(): void
    {
        // Checked again here: the command filtered on it, but time passed.
        if (! $this->user->hasVerifiedEmail()) {
            return;
        }

        DB::transaction(function (): void {
            // If two jobs for the same user run at once (the command was
            // started twice), the second waits here and then finds every
            // listing already recorded as delivered.
            User::query()->whereKey($this->user->getKey())->lockForUpdate()->first();

            $sections = $this->user->jobAlerts()
                ->where('is_active', true)
                ->with('tag')
                ->orderBy('id')
                ->get()
                ->map(fn (JobAlert $alert) => ['alert' => $alert, 'listings' => $alert->newMatches()->get()])
                ->filter(fn (array $section) => $section['listings']->isNotEmpty())
                ->values();

            if ($sections->isEmpty()) {
                return;
            }

            // Everything that matched is recorded, including listings beyond
            // the per-alert limit, so they do not come back tomorrow as stale "new" ones.
            $sentAt = now();
            DB::table('job_alert_deliveries')->insert($sections->flatMap(
                fn (array $section) => $section['listings']->map(fn ($listing) => [
                    'job_alert_id' => $section['alert']->id,
                    'job_listing_id' => $listing->id,
                    'sent_at' => $sentAt,
                ])
            )->all());

            // Sent inside the transaction: if sending fails, the deliveries
            // are rolled back and the retry sends the same listings again.
            Mail::to($this->user)->send(new DailyAlertDigest($this->user, $sections));
        });
    }
}
