<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers behind the statistics page. Every figure is counted by
 * PostgreSQL (GROUP BY), so the page costs a handful of small queries
 * however many listings there are.
 *
 * Companies are compared case-insensitively ("Acme" and "ACME" are one).
 */
class JobStats
{
    public const TOP_TAGS = 15;

    public const TOP_CITIES = 10;

    public const TREND_WEEKS = 12;

    /**
     * @return array{openListings: int, companies: int, lastFetchedAt: ?CarbonImmutable}
     */
    public function summary(): array
    {
        $open = $this->openListings()
            ->selectRaw('count(*) as listings, count(DISTINCT lower(company)) as companies')
            ->first();

        $lastFetchedAt = DB::table('sources')->max('last_fetched_at');

        return [
            'openListings' => (int) $open->listings,
            'companies' => (int) $open->companies,
            'lastFetchedAt' => $lastFetchedAt ? CarbonImmutable::parse($lastFetchedAt) : null,
        ];
    }

    /**
     * Most wanted technologies among open listings. Ranked by how many
     * companies ask for them, not by listings: one company opening twenty
     * roles with the same stack would otherwise fill the top of the list.
     *
     * @return Collection<int, object{name: string, slug: string, category: string, listings: int, companies: int}>
     */
    public function topTags(?string $category = null): Collection
    {
        return DB::table('job_listing_tags as jt')
            ->join('tags', 'tags.id', '=', 'jt.tag_id')
            ->join('job_listings as jl', 'jl.id', '=', 'jt.job_listing_id')
            ->whereNull('jl.closed_at')
            ->when($category, fn (Builder $q) => $q->where('tags.category', $category))
            ->groupBy('tags.id', 'tags.name', 'tags.slug', 'tags.category')
            ->select('tags.name', 'tags.slug', 'tags.category')
            ->selectRaw('count(*) as listings, count(DISTINCT lower(jl.company)) as companies')
            ->orderByDesc('companies')
            ->orderByDesc('listings')
            ->orderBy('tags.name')
            ->limit(self::TOP_TAGS)
            ->get()
            ->map(function (object $row) {
                $row->listings = (int) $row->listings;
                $row->companies = (int) $row->companies;

                return $row;
            });
    }

    /**
     * Open listings per city. Listings without a city (mostly remote ones)
     * come back as one row with city null.
     *
     * @return Collection<int, object{city: ?string, listings: int}>
     */
    public function cities(): Collection
    {
        return $this->openListings()
            ->select('city')
            ->selectRaw('count(*) as listings')
            ->groupBy('city')
            ->orderByDesc('listings')
            ->orderBy('city')
            ->limit(self::TOP_CITIES)
            ->get()
            ->map(function (object $row) {
                $row->listings = (int) $row->listings;

                return $row;
            });
    }

    /**
     * Listings first seen per week, oldest first, for the last
     * TREND_WEEKS weeks including the current one. Closed listings count
     * too: this is history, not what is open today.
     *
     * Weeks run Monday to Sunday in Jakarta time. A listing first seen on
     * Monday at 05:00 WIB is still Sunday in UTC, so the grouping converts
     * before truncating. Weeks without listings are filled in with 0,
     * which GROUP BY alone would leave out.
     *
     * @return Collection<int, array{week: CarbonImmutable, listings: int}>
     */
    public function weeklyNew(): Collection
    {
        $timezone = config('app.display_timezone');
        $thisWeek = CarbonImmutable::now($timezone)->startOfWeek(WeekDay::Monday);
        $firstWeek = $thisWeek->subWeeks(self::TREND_WEEKS - 1);

        $counts = DB::table('job_listings')
            ->where('first_seen_at', '>=', $firstWeek->utc())
            ->selectRaw(
                "to_char(date_trunc('week', first_seen_at AT TIME ZONE ?), 'YYYY-MM-DD') as week, count(*) as listings",
                [$timezone],
            )
            ->groupBy('week')
            ->pluck('listings', 'week');

        return collect(range(0, self::TREND_WEEKS - 1))->map(function (int $i) use ($firstWeek, $counts) {
            $week = $firstWeek->addWeeks($i);

            return ['week' => $week, 'listings' => (int) ($counts[$week->format('Y-m-d')] ?? 0)];
        });
    }

    private function openListings(): Builder
    {
        return DB::table('job_listings')->whereNull('closed_at');
    }
}
