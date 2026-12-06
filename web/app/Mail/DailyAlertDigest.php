<?php

namespace App\Mail;

use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * Not queued itself: it is sent from inside the SendDailyAlertDigest job.
 */
class DailyAlertDigest extends Mailable
{
    /**
     * @param  Collection<int, array{alert: JobAlert, listings: EloquentCollection<int, JobListing>}>  $sections
     */
    public function __construct(
        public User $user,
        public Collection $sections,
    ) {}

    public function envelope(): Envelope
    {
        $total = $this->sections->sum(fn (array $section) => $section['listings']->count());

        return new Envelope(subject: "{$total} lowongan baru untuk alert Anda");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.daily-alert-digest',
            with: ['limit' => JobAlert::MAX_LISTINGS_PER_EMAIL],
        );
    }
}
