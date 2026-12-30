<?php

namespace App\Models;

use App\Queries\JobSearch;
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

    // search_vector is filled by PostgreSQL, see its migration.
    private const MATCHES_WORDS = "job_listings.search_vector @@ to_tsquery('simple', ?)";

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
            ->withPivot('external_id', 'url', 'last_seen_at')
            ->orderBy('job_listing_sources.position')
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
     * Other open listings that ask for the same experience, the ones sharing
     * the most technologies first.
     *
     * Only for a listing that names its experience: without a number there is
     * nothing honest to compare.
     *
     * @return Builder<self>
     */
    public function similar(): Builder
    {
        return self::query()
            ->open()
            ->whereKeyNot($this->getKey())
            ->where('min_experience_years', $this->min_experience_years)
            ->withCount(['tags as shared_tags_count' => fn (Builder $q) => $q->whereKey($this->tags->modelKeys())])
            ->orderByDesc('shared_tags_count')
            ->newestFirst();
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

    /**
     * The start of the description, cut between two words. Str::limit() can
     * do that too, but it joins the paragraphs into one.
     */
    protected function descriptionExcerpt(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->description === null || mb_strlen($this->description) <= self::DESCRIPTION_EXCERPT_LENGTH) {
                return $this->description;
            }

            $start = mb_substr($this->description, 0, self::DESCRIPTION_EXCERPT_LENGTH);

            return preg_replace('/\s+\S*$/u', '', $start).'…';
        });
    }

    /**
     * One entry per source, for links. A company board can post the same role
     * once per office; those postings merge into one listing (same dedup
     * hash) and should still show a single "via ..." link, to the posting the
     * fetcher put first.
     *
     * Postings missing from the latest fetch are gone, so their link would be
     * dead. On a closed listing all of them are, and the source must still be
     * named.
     *
     * @return Collection<int, Source>
     */
    public function distinctSources(): Collection
    {
        $live = $this->sources->filter(fn (Source $source): bool => $source->last_fetched_at === null
            || $source->last_fetched_at->lte($source->pivot->last_seen_at));

        return ($live->isEmpty() ? $this->sources : $live)->unique('id')->values();
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    /**
     * Listings that contain every word of $term, in any order, in the title
     * or company, and optionally in the description.
     */
    #[Scope]
    protected function search(Builder $query, ?string $term, bool $inDescription = false): void
    {
        if (blank($term)) {
            return;
        }

        $query->whereRaw(self::MATCHES_WORDS, [self::toSearchQuery($term, $inDescription ? '' : 'AB')]);
    }

    /**
     * Puts title and company matches first. Only useful for a search that
     * includes the description, where a word mentioned in passing counts too.
     */
    #[Scope]
    protected function titleMatchesFirst(Builder $query, ?string $term): void
    {
        $query->orderByRaw('('.self::MATCHES_WORDS.') desc', [self::toSearchQuery((string) $term, 'AB')]);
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

    /**
     * Listings someone with this many years can apply to: the ones that ask
     * for that many or fewer. From JobSearch::MAX_YEARS up nothing is out of
     * reach, so every listing that names a number matches.
     */
    #[Scope]
    protected function experience(Builder $query, int|string|null $years): void
    {
        match (true) {
            blank($years) => null,
            $years === JobSearch::UNKNOWN_YEARS => $query->whereNull('min_experience_years'),
            (int) $years >= JobSearch::MAX_YEARS => $query->whereNotNull('min_experience_years'),
            default => $query->where('min_experience_years', '<=', (int) $years),
        };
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
     * not say. Read by the fetcher from the title and description.
     *
     * Internships are worded differently: many take only current students,
     * so "open to fresh graduates" could be wrong.
     */
    protected function experienceLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => match (true) {
            $this->min_experience_years === null => null,
            $this->min_experience_years === 0 => $this->level === 'intern' ? 'Tanpa syarat pengalaman' : 'Terbuka untuk fresh graduate',
            default => "Min. {$this->min_experience_years} thn pengalaman",
        });
    }

    /**
     * User input as a tsquery: "php junior" becomes 'php':*AB & 'junior':*AB.
     * $weights limits where a word may be found; empty means anywhere.
     *
     * Quoting each word makes PostgreSQL read it as text, never as an
     * operator, and split it the same way it split the listings ("node.js").
     */
    private static function toSearchQuery(string $term, string $weights): string
    {
        // Slashes as in the migration; \p{C} are control characters.
        // Invalid UTF-8 makes preg_split return false: nothing to search for.
        $words = preg_split('#[\s/\p{C}]+#u', $term, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' & ', array_map(function (string $word) use ($weights): string {
            // "lara" should find "Laravel", but "go" should not find "Google"
            // and "C++", which PostgreSQL reduces to "c", not every c-word.
            $prefix = mb_strlen(preg_replace('/[^\p{L}\p{N}]/u', '', $word)) >= 3 ? '*' : '';
            $flags = $prefix.$weights;

            return "'".str_replace(['\\', "'"], ['\\\\', "''"], $word)."'".($flags === '' ? '' : ":{$flags}");
        }, $words));
    }

    /**
     * Without this, a user typing "%" or "_" would get wildcard matches.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
