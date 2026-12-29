<?php

namespace App\Models;

use App\Queries\JobSearch;
use Database\Factories\JobAlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

#[Fillable(['keyword', 'location', 'remote_type', 'level', 'experience', 'tag_id', 'is_active'])]
class JobAlert extends Model
{
    /** @use HasFactory<JobAlertFactory> */
    use HasFactory;

    public const FILTERS = ['keyword', 'location', 'remote_type', 'level', 'experience', 'tag_id'];

    // Each active alert is a section of the user's daily email.
    public const MAX_PER_USER = 10;

    // "New" for the daily email: first seen by the fetcher this recently.
    public const NEW_WITHIN_DAYS = 7;

    // Shown per alert in one email; the rest are behind a "see all" link.
    public const MAX_LISTINGS_PER_EMAIL = 10;

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'tag_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /**
     * Listings to email for this alert: built from the same scopes as the job
     * list, so an email never disagrees with the website, then narrowed to
     * recent listings that may be emailed and were not sent for this alert.
     *
     * @return Builder<JobListing>
     */
    public function newMatches(): Builder
    {
        return JobListing::query()
            ->open()
            ->search($this->keyword)
            ->location($this->location)
            ->remoteType($this->remote_type)
            ->level($this->level)
            ->experience($this->experience)
            ->tagged($this->tag?->slug)
            ->where('job_listings.first_seen_at', '>=', now()->subDays(self::NEW_WITHIN_DAYS))
            // A listing found on several sources is fine if one of them allows email.
            ->whereHas('sources', fn (Builder $q) => $q->where('sources.allow_email', true))
            ->whereNotExists(fn (QueryBuilder $q) => $q
                ->selectRaw('1')
                ->from('job_alert_deliveries')
                ->whereColumn('job_alert_deliveries.job_listing_id', 'job_listings.id')
                ->where('job_alert_deliveries.job_alert_id', $this->id))
            ->newestFirst();
    }

    /**
     * The same filters as query parameters of the job list, for a
     * "show matching jobs" link. Kept with filled(): a bare array_filter()
     * also drops "0" years of experience.
     *
     * @return array<string, string>
     */
    public function listFilters(): array
    {
        return array_filter([
            'q' => $this->keyword,
            'location' => $this->location,
            'remote' => $this->remote_type,
            'level' => $this->level,
            'experience' => $this->experience,
            'tag' => $this->tag?->slug,
        ], filled(...));
    }

    /**
     * For example "Backend · Palembang · Junior · Pengalaman 0 tahun · Laravel".
     */
    protected function summary(): Attribute
    {
        return Attribute::get(fn (): string => implode(' · ', array_filter([
            $this->keyword,
            $this->location,
            JobListing::REMOTE_TYPES[$this->remote_type] ?? null,
            JobListing::LEVELS[$this->level] ?? null,
            $this->experience === null ? null : JobSearch::experienceLabel($this->experience),
            $this->tag?->name,
        ], filled(...))));
    }
}
