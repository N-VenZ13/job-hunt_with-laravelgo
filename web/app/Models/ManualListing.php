<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ManualListingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What an admin typed in. Visitors never see this row directly: the fetcher
 * turns it into a JobListing on its next run.
 */
#[Fillable(['title', 'company', 'location', 'remote_type', 'level', 'salary', 'description', 'url', 'expires_at'])]
class ManualListing extends Model
{
    /** @use HasFactory<ManualListingFactory> */
    use HasFactory;

    public const DEFAULT_DAYS = 30;

    public const MAX_DAYS = 90;

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * The moment a listing ends when $lastDay (Y-m-d) is the last day it is
     * shown: midnight in Jakarta at the end of that day. In UTC, because
     * Eloquent does not convert other timezones when saving.
     */
    public static function expiryAfter(string $lastDay): CarbonImmutable
    {
        return CarbonImmutable::parse($lastDay, config('app.display_timezone'))->addDay()->utc();
    }

    /**
     * The inverse of expiryAfter(), for the form and the list.
     */
    protected function lastDay(): Attribute
    {
        return Attribute::get(fn (): CarbonImmutable => $this->expires_at
            ->timezone(config('app.display_timezone'))
            ->subDay());
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
