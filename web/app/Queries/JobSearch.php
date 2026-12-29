<?php

namespace App\Queries;

use App\Models\JobListing;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * One search on the job list: the validated query string and everything the
 * page says about it.
 */
class JobSearch
{
    // The last column of the chart, "8+", holds everything from here up.
    public const MAX_YEARS = 8;

    // Listings that do not say how much experience they want.
    public const UNKNOWN_YEARS = 'unknown';

    /**
     * Every choice of experience, by its value in the URL and in an alert.
     *
     * @return array<int|string, string>
     */
    public static function experienceChoices(): array
    {
        $years = array_map(fn (int $n): string => "{$n} tahun", range(0, self::MAX_YEARS - 1));

        return [...$years, self::MAX_YEARS => self::MAX_YEARS.'+ tahun', self::UNKNOWN_YEARS => 'tidak disebut'];
    }

    /**
     * For example "Pengalaman 0 tahun".
     */
    public static function experienceLabel(string $value): string
    {
        return 'Pengalaman '.self::experienceChoices()[$value];
    }

    /**
     * Only the filters in use. Kept with filled(), not with a bare
     * array_filter(): that one also drops "0", the most important choice here.
     *
     * @var array<string, string>
     */
    public readonly array $filters;

    /**
     * @param  array<string, mixed>  $validated
     */
    public function __construct(array $validated)
    {
        $filters = array_filter($validated, filled(...));

        // An unticked box, which only an edited URL sends as "0".
        if (! ($filters['in_description'] ?? false)) {
            unset($filters['in_description']);
        }

        $this->filters = $filters;
    }

    /**
     * @return Builder<JobListing>
     */
    public function listings(): Builder
    {
        return $this->withoutExperience()->experience($this->filters['experience'] ?? null);
    }

    /**
     * Every filter except experience: the base for the chart, whose columns
     * must show what each choice would give, not only the current one.
     *
     * @return Builder<JobListing>
     */
    private function withoutExperience(): Builder
    {
        return JobListing::query()
            ->open()
            ->search($this->filters['q'] ?? null, $this->searchesDescriptions())
            ->location($this->filters['location'] ?? null)
            ->remoteType($this->filters['remote'] ?? null)
            ->level($this->filters['level'] ?? null)
            ->tagged($this->filters['tag'] ?? null);
    }

    /**
     * Listings that ask for exactly this many years, for the previews.
     *
     * @return Builder<JobListing>
     */
    public function askingFor(int $years): Builder
    {
        return $this->withoutExperience()->where('min_experience_years', $years);
    }

    /**
     * Number of listings per year asked for, 0 to MAX_YEARS, plus the ones
     * that do not say. Years without a listing are present as 0.
     *
     * @return array<int|string, int>
     */
    public function countsByYears(): array
    {
        $counts = array_fill_keys([...range(0, self::MAX_YEARS), self::UNKNOWN_YEARS], 0);

        $rows = $this->withoutExperience()->toBase()
            ->selectRaw('min_experience_years as years, count(*) as listings')
            ->groupBy('years')
            ->get();

        foreach ($rows as $row) {
            $key = $row->years === null ? self::UNKNOWN_YEARS : min((int) $row->years, self::MAX_YEARS);
            $counts[$key] += $row->listings;
        }

        return $counts;
    }

    public function isEmpty(): bool
    {
        return $this->filters === [];
    }

    /**
     * The visitor's years of experience, or null when not chosen.
     */
    public function years(): ?int
    {
        $value = $this->filters['experience'] ?? null;

        return $value === null || $value === self::UNKNOWN_YEARS ? null : (int) $value;
    }

    public function searchesDescriptions(): bool
    {
        return isset($this->filters['q'], $this->filters['in_description']);
    }

    /**
     * The same search with some filters changed; null removes one.
     *
     * @param  array<string, mixed>  $changes
     */
    public function url(array $changes = []): string
    {
        return route('jobs.index', array_filter([...$this->filters, ...$changes], filled(...)));
    }

    /**
     * For example "18 lowongan junior di Jakarta", or in two lines
     * "Pengalaman 0 tahun?" and "Ada 11 lowongan untukmu".
     */
    public function heading(int $total): string
    {
        $what = $this->describe();
        $number = number_format($total, 0, ',', '.');
        $years = $this->isEmpty() ? 0 : $this->years();

        if ($years === null) {
            return ($this->filters['experience'] ?? null) === self::UNKNOWN_YEARS
                ? "{$number} {$what} tidak menyebut pengalaman"
                : "{$number} {$what}";
        }

        $label = $years === self::MAX_YEARS ? "{$years} tahun lebih" : "{$years} tahun";

        return match (true) {
            $total === 0 => "Belum ada {$what} untuk pengalaman {$label}",
            $what === 'lowongan' => "Pengalaman {$label}?\nAda {$number} lowongan untukmu",
            default => "Pengalaman {$label}?\nAda {$number} {$what}",
        };
    }

    /**
     * What the visitor has narrowed down, each with a link that undoes it.
     *
     * @return array<string, array{label: string, url: string}>
     */
    public function activeFilters(): array
    {
        $labels = [
            'experience' => self::experienceLabel(...),
            'q' => fn (string $v): string => "\"{$v}\"",
            'in_description' => fn (): string => 'Termasuk deskripsi',
            'location' => fn (string $v): string => $v,
            'remote' => fn (string $v): string => JobListing::REMOTE_TYPES[$v],
            'level' => fn (string $v): string => JobListing::LEVELS[$v],
            'tag' => fn (): string => $this->tagName(),
        ];

        $active = [];
        foreach (array_intersect_key($labels, $this->filters) as $name => $label) {
            $active[$name] = ['label' => $label((string) $this->filters[$name]), 'url' => $this->url([$name => null])];
        }

        return $active;
    }

    /**
     * Only tags that lead to at least one open listing, plus the one in use,
     * so the form still shows it after its last listing closed.
     *
     * @return Collection<int, Tag>
     */
    public function tagOptions(): Collection
    {
        return once(fn () => Tag::query()
            ->whereHas('jobListings', fn ($q) => $q->open())
            ->when($this->filters['tag'] ?? null, fn ($q, $slug) => $q->orWhere('slug', $slug))
            ->orderBy('name')
            ->get(['id', 'slug', 'name']));
    }

    /**
     * The search as fields of the alert form.
     *
     * @return array<string, mixed>
     */
    public function alertFields(): array
    {
        return array_filter([
            'keyword' => $this->filters['q'] ?? null,
            'location' => $this->filters['location'] ?? null,
            'remote_type' => $this->filters['remote'] ?? null,
            'level' => $this->filters['level'] ?? null,
            'experience' => $this->filters['experience'] ?? null,
            'tag_id' => $this->tag()?->id,
        ], filled(...));
    }

    private function describe(): string
    {
        $level = JobListing::LEVELS[$this->filters['level'] ?? ''] ?? null;
        $remote = JobListing::REMOTE_TYPES[$this->filters['remote'] ?? ''] ?? null;

        return implode(' ', array_filter([
            'lowongan',
            $this->tag()?->name,
            $level ? mb_strtolower($level) : null,
            $remote ? mb_strtolower($remote) : null,
            isset($this->filters['q']) ? "\"{$this->filters['q']}\"" : null,
            isset($this->filters['location']) ? "di {$this->filters['location']}" : null,
        ]));
    }

    private function tag(): ?Tag
    {
        return isset($this->filters['tag']) ? $this->tagOptions()->firstWhere('slug', $this->filters['tag']) : null;
    }

    private function tagName(): string
    {
        return $this->tag()->name;
    }
}
