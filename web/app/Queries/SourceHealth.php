<?php

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Health of every source, read from the fetch_logs the Go fetcher writes.
 * Four queries whatever the number of sources: each one answers a question
 * for all sources at once, and the results are joined in PHP by source id.
 */
class SourceHealth
{
    // The longest adapter interval is 6 hours, so this is about four missed runs.
    public const STALE_AFTER_HOURS = 24;

    public const WINDOW_DAYS = 7;

    /**
     * @return Collection<int, SourceStatus> active sources first, then by name
     */
    public function all(): Collection
    {
        $sources = DB::table('sources')
            ->select('id', 'name', 'is_active', 'last_fetched_at')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        // The newest log of each source. DISTINCT ON keeps the first row per
        // source_id in the ORDER BY, which the (source_id, started_at) index
        // serves directly.
        $latest = DB::table('fetch_logs')
            ->selectRaw('DISTINCT ON (source_id) source_id, status, error_kind, duration_ms, started_at')
            ->orderBy('source_id')
            ->orderByDesc('started_at')
            ->get()
            ->keyBy('source_id');

        // Attempts, successes and average duration in one pass (FILTER is
        // a conditional count, standard SQL supported by PostgreSQL).
        $window = DB::table('fetch_logs')
            ->where('started_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->groupBy('source_id')
            ->selectRaw("source_id, count(*) as attempts, count(*) FILTER (WHERE status = 'success') as successes, round(avg(duration_ms)) as average_ms")
            ->get()
            ->keyBy('source_id');

        // A listing found on two sources counts for both.
        $openListings = DB::table('job_listing_sources as jls')
            ->join('job_listings as jl', 'jl.id', '=', 'jls.job_listing_id')
            ->whereNull('jl.closed_at')
            ->groupBy('jls.source_id')
            ->selectRaw('jls.source_id, count(DISTINCT jls.job_listing_id) as listings')
            ->pluck('listings', 'source_id');

        $staleBefore = now()->subHours(self::STALE_AFTER_HOURS);

        return $sources->map(function (object $source) use ($latest, $window, $openListings, $staleBefore) {
            $last = $latest->get($source->id);
            $stats = $window->get($source->id);
            $lastSuccessAt = $source->last_fetched_at ? CarbonImmutable::parse($source->last_fetched_at) : null;

            $state = match (true) {
                ! $source->is_active => SourceStatus::INACTIVE,
                $last === null => SourceStatus::NEVER,
                $lastSuccessAt === null || $lastSuccessAt->lt($staleBefore) => SourceStatus::STALE,
                $last->status === 'failed' => SourceStatus::FAILING,
                default => SourceStatus::HEALTHY,
            };

            return new SourceStatus(
                name: $source->name,
                state: $state,
                openListings: (int) ($openListings[$source->id] ?? 0),
                lastAttemptAt: $last ? CarbonImmutable::parse($last->started_at) : null,
                lastAttemptFailed: $last?->status === 'failed',
                lastErrorKind: $last?->error_kind,
                lastDurationMs: $last ? (int) $last->duration_ms : null,
                lastSuccessAt: $lastSuccessAt,
                attempts: (int) ($stats->attempts ?? 0),
                successes: (int) ($stats->successes ?? 0),
                averageDurationMs: isset($stats->average_ms) ? (int) $stats->average_ms : null,
            );
        });
    }
}
