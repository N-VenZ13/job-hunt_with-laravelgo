<?php

namespace App\Queries;

use Carbon\CarbonImmutable;

/**
 * The health of one source, as shown on the public status page.
 */
final readonly class SourceStatus
{
    public const HEALTHY = 'healthy';

    public const FAILING = 'failing';   // last attempt failed, but a recent one worked

    public const STALE = 'stale';       // no success for SourceHealth::STALE_AFTER_HOURS

    public const NEVER = 'never';       // never attempted yet

    public const INACTIVE = 'inactive'; // switched off in the sources table

    public const STATE_LABELS = [
        self::HEALTHY => 'Sehat',
        self::FAILING => 'Gagal terakhir',
        self::STALE => 'Tertinggal',
        self::NEVER => 'Belum pernah diambil',
        self::INACTIVE => 'Nonaktif',
    ];

    // fetch_logs.error_kind, written by the Go fetcher (internal/runner/errorkind.go).
    public const ERROR_LABELS = [
        'timeout' => 'Sumber tidak menjawab tepat waktu',
        'unreachable' => 'Sumber tidak bisa dihubungi',
        'rate_limited' => 'Dibatasi sumber (terlalu banyak permintaan)',
        'server_error' => 'Server sumber sedang bermasalah',
        'http_error' => 'Ditolak sumber (halaman tidak ada atau tidak diizinkan)',
        'bad_response' => 'Format data dari sumber berubah',
        'no_listings' => 'Sumber tidak mengembalikan lowongan',
        'save_failed' => 'Gagal menyimpan ke database',
        'cancelled' => 'Pengambilan dihentikan',
        'internal' => 'Kesalahan di fetcher',
    ];

    public function __construct(
        public string $name,
        public string $state,
        public int $openListings,
        public ?CarbonImmutable $lastAttemptAt,
        public bool $lastAttemptFailed,
        public ?string $lastErrorKind,
        public ?int $lastDurationMs,
        public ?CarbonImmutable $lastSuccessAt,
        public int $attempts,
        public int $successes,
        public ?int $averageDurationMs,
    ) {}

    public function stateLabel(): string
    {
        return self::STATE_LABELS[$this->state];
    }

    /**
     * Only the category: the raw message can contain SQL, constraint names
     * or URLs, which do not belong on a public page.
     */
    public function errorLabel(): ?string
    {
        if (! $this->lastAttemptFailed) {
            return null;
        }

        // A kind the fetcher learned before this page did.
        return self::ERROR_LABELS[$this->lastErrorKind] ?? 'Kesalahan lain';
    }

    public static function formatDuration(?int $ms): string
    {
        if ($ms === null) {
            return '–';
        }

        return $ms < 1000
            ? $ms.' ms'
            : number_format($ms / 1000, 1, ',', '.').' dtk';
    }
}
