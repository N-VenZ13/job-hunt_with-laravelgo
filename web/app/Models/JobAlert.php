<?php

namespace App\Models;

use Database\Factories\JobAlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['keyword', 'location', 'remote_type', 'level', 'is_active'])]
class JobAlert extends Model
{
    /** @use HasFactory<JobAlertFactory> */
    use HasFactory;

    public const FILTERS = ['keyword', 'location', 'remote_type', 'level'];

    // Each alert becomes one queued job and one email a day.
    public const MAX_PER_USER = 10;

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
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
     * The same filters as query parameters of the job list, for a
     * "show matching jobs" link.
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
        ]);
    }

    /**
     * For example "Laravel · Palembang · Remote · Junior".
     */
    protected function summary(): Attribute
    {
        return Attribute::get(fn (): string => implode(' · ', array_filter([
            $this->keyword,
            $this->location,
            JobListing::REMOTE_TYPES[$this->remote_type] ?? null,
            JobListing::LEVELS[$this->level] ?? null,
        ])));
    }
}
