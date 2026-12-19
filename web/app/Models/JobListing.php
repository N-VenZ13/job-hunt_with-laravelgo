<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\JobListingFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Rows are written by the Go fetcher; the website only reads them.
 */
class JobListing extends Model
{
    /** @use HasFactory<JobListingFactory> */
    use HasFactory;

    // Keys are the values stored in the database, values are what users see.
    public const LEVELS = [
        'intern' => 'Magang',
        'junior' => 'Junior',
        'mid' => 'Mid',
        'senior' => 'Senior',
        'lead' => 'Lead',
    ];

    public const REMOTE_TYPES = [
        'remote' => 'Remote',
        'hybrid' => 'Hybrid',
        'onsite' => 'On-site',
    ];

    public const DESCRIPTION_EXCERPT_LENGTH = 600;

    private const SALARY_PERIODS = [
        'hour' => 'jam',
        'month' => 'bulan',
        'year' => 'tahun',
    ];

    protected function casts(): array
    {
        return [
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'min_experience_years' => 'integer',
            'posted_at' => 'immutable_datetime',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsToMany<Source, $this>
     */
    public function sources(): BelongsToMany
    {
        return $this->belongsToMany(Source::class, 'job_listing_sources')
            ->withPivot('external_id', 'url')
            ->orderBy('job_listing_sources.first_seen_at');
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'job_listing_tags')->orderBy('tags.name');
    }

    /**
     * Tracker rows of all users. Pages load only the current user's row,
     * e.g. with(['applications' => fn ($q) => $q->whereBelongsTo($user)]).
     *
     * @return HasMany<JobApplication, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    /**
     * Company careers pages (sources of type "ats": Greenhouse, Workable)
     * publish the employer's own text without reuse terms, so only an excerpt
     * is shown and the reader is sent to the original. Sources that allow
     * republishing, such as Remotive, are shown in full. The full text stays
     * in the database for search.
     *
     * A vacancy found on both kinds stays an excerpt: the saved text may be
     * the careers page's.
     */
    public function showsFullDescription(): bool
    {
        return $this->sources->isNotEmpty() && $this->sources->doesntContain('type', 'ats');
    }

    protected function descriptionExcerpt(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->description === null
            ? null
            : Str::limit($this->description, self::DESCRIPTION_EXCERPT_LENGTH, '…', preserveWords: true));
    }

    /**
     * One entry per source, for links. A company board can post the same role
     * once per office; those postings merge into one listing (same dedup
     * hash) and should still show a single "via ..." link.
     *
     * @return Collection<int, Source>
     */
    public function distinctSources(): Collection
    {
        return $this->sources->unique('id')->values();
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $pattern = '%'.self::escapeLike(trim($term)).'%';

        // Eloquent already wraps a scope's wheres in parentheses, but the
        // explicit group keeps this correct if the code is ever moved out of
        // a scope, where a bare OR would bypass every other filter.
        $query->where(fn (Builder $q) => $q
            ->whereLike('title', $pattern)
            ->orWhereLike('company', $pattern));
    }

    #[Scope]
    protected function location(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $pattern = '%'.self::escapeLike(trim($term)).'%';

        $query->where(fn (Builder $q) => $q
            ->whereLike('location', $pattern)
            ->orWhereLike('city', $pattern));
    }

    #[Scope]
    protected function remoteType(Builder $query, ?string $type): void
    {
        $query->when($type, fn (Builder $q) => $q->where('remote_type', $type));
    }

    #[Scope]
    protected function level(Builder $query, ?string $level): void
    {
        $query->when($level, fn (Builder $q) => $q->where('level', $level));
    }

    #[Scope]
    protected function tagged(Builder $query, ?string $slug): void
    {
        // EXISTS rather than a join, so a listing can never appear twice.
        $query->when($slug, fn (Builder $q) => $q->whereHas('tags', fn (Builder $tags) => $tags->where('slug', $slug)));
    }

    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        // Not every source gives a posting date; fall back to when we first saw it.
        $query->orderByRaw('coalesce(posted_at, first_seen_at) desc')->orderByDesc('id');
    }

    /**
     * The date shown to users: when it was posted, or when we first saw it.
     */
    protected function publishedAt(): Attribute
    {
        return Attribute::get(fn (): CarbonImmutable => $this->posted_at ?? $this->first_seen_at);
    }

    /**
     * For example "USD 40.000–55.000 / tahun", or null when the salary is unknown.
     */
    protected function salaryLabel(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->salary_min === null) {
                return null;
            }

            $format = fn (int $n): string => number_format($n, 0, ',', '.');
            $max = $this->salary_max ?? $this->salary_min;

            $range = $max === $this->salary_min
                ? $format($this->salary_min)
                : $format($this->salary_min).'–'.$format($max);

            $label = trim(($this->salary_currency ?? '').' '.$range);
            $period = self::SALARY_PERIODS[$this->salary_period] ?? null;

            return $period ? "{$label} / {$period}" : $label;
        });
    }

    /**
     * For example "Min. 2 thn pengalaman", or null when the listing does
     * not say. Read by the fetcher from the description.
     */
    protected function experienceLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => match (true) {
            $this->min_experience_years === null => null,
            $this->min_experience_years === 0 => 'Terbuka untuk fresh graduate',
            default => "Min. {$this->min_experience_years} thn pengalaman",
        });
    }

    /**
     * Without this, a user typing "%" or "_" would get wildcard matches.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
